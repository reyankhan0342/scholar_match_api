<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Local-only text extraction; does not call AI or save the student's content. */
class ResearchProposalTextExtractor
{
    public function extract(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $text = '';
        $status = 'extracted';
        $message = 'Review the extracted suggestions before saving the research proposal.';

        try {
            if ($extension === 'pdf') {
                if (!class_exists(\Smalot\PdfParser\Parser::class)) {
                    throw new RuntimeException('Install PDF parser first: composer require smalot/pdfparser');
                }
                $parser = new \Smalot\PdfParser\Parser();
                $text = $parser->parseFile($file->getRealPath())->getText();
            } elseif ($extension === 'docx') {
                $text = $this->readDocx($file->getRealPath());
            } elseif ($extension === 'doc') {
                $status = 'unsupported_text_extraction';
                $message = 'The .doc document was uploaded, but automatic text extraction is not supported. Convert it to PDF or DOCX, or enter research details manually.';
            }
        } catch (Throwable $e) {
            $status = 'extraction_failed';
            $message = 'The document was uploaded, but its text could not be extracted. Use a text-based PDF/DOCX or enter research details manually.';
        }

        $text = $this->normalizeText($text);
        if ($status === 'extracted' && mb_strlen($text) < 80) {
            $status = 'insufficient_text';
            $message = 'Document uploaded, but very little selectable text was found. Scanned PDFs require OCR; enter details manually if needed.';
        }

        return [
            'status' => $status,
            'message' => $message,
            'extracted_text_length' => mb_strlen($text),
            'suggested_fields' => $status === 'extracted' ? $this->suggest($text) : [],
            'requires_student_review' => true,
        ];
    }

    private function readDocx(string $path): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is required for DOCX.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Cannot open DOCX.');
        }
        try {
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
        if (!is_string($xml) || strlen($xml) > 12 * 1024 * 1024) {
            throw new RuntimeException('DOCX content missing or too large.');
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('Invalid DOCX content.');
            }
            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $paragraphs = [];
            foreach ($xpath->query('//w:body//w:p') as $paragraph) {
                $line = '';
                foreach ($xpath->query('.//w:t', $paragraph) as $node) {
                    $line .= $node->textContent;
                }
                if (trim($line) !== '') {
                    $paragraphs[] = $line;
                }
            }
            return implode("\n", $paragraphs);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        return mb_substr(trim($text), 0, 100000);
    }

    private function suggest(string $text): array
    {
        // PDF text extraction can repeat page headers/footers and split a title
        // across two lines. Work with complete lines, not fuzzy heading substrings.
        $rawLines = preg_split('/\n/u', $text) ?: [];
        $lines = [];
        foreach ($rawLines as $line) {
            $line = trim(str_replace("\f", '', (string) $line));
            if ($line === '' || preg_match('/^ScholarMatch\s*\|.*\bPage\s+\d+\s*$/iu', $line)) {
                continue;
            }
            $lines[] = $line;
        }

        $result = [];
        $title = $this->findTitle($lines);
        if ($title !== null) {
            $result['title'] = mb_substr($title, 0, 255);
        }

        $headings = [
            'research_field' => '/^(?:research field|research area|field of study)\s*:?$/iu',
            'keywords' => '/^(?:keywords?|key words?)\s*:?$/iu',
            'abstract' => '/^(?:abstract|summary)\s*:?$/iu',
            'research_objectives' => '/^(?:research objectives?|objectives?|aims?(?: and objectives?)?)\s*:?$/iu',
            'research_methodology' => '/^(?:research methodology|methodology|research methods?|methods?)\s*:?$/iu',
            'expected_outcomes' => '/^(?:expected outcomes?|expected results?|anticipated outcomes?)\s*:?$/iu',
        ];
        // These headings terminate a preceding section, even when they are
        // not fields we store in the research proposal database.
        $stopHeading = '/^(?:background(?: and problem statement)?|introduction|problem statement|research questions?|literature review|related work|significance(?: of the study)?|scope|limitations?|timeline|work plan|references|bibliography|conclusion|ethical considerations?)\s*:?$/iu';

        $active = null;
        $sections = [];
        foreach ($lines as $line) {
            $headingFound = false;
            foreach ($headings as $field => $pattern) {
                if (preg_match($pattern, $line)) {
                    $active = $field;
                    $sections[$field] ??= [];
                    $headingFound = true;
                    break;
                }
            }
            if ($headingFound) {
                continue;
            }
            if (preg_match($stopHeading, $line)) {
                $active = null;
                continue;
            }
            if ($active !== null) {
                $sections[$active][] = $line;
            }
        }

        foreach ($sections as $field => $partLines) {
            $value = trim(implode("\n", $partLines));
            if ($field === 'keywords') {
                $values = preg_split('/[,;\n]+/u', $value) ?: [];
                $values = array_values(array_unique(array_filter(array_map('trim', $values))));
                if ($values !== []) {
                    $result['keywords'] = array_slice(array_map(
                        fn (string $v): string => mb_substr($v, 0, 100), $values
                    ), 0, 30);
                }
            } elseif ($field === 'research_field') {
                if ($value !== '') {
                    $result[$field] = mb_substr(preg_replace('/\s*\n\s*/u', ' ', $value) ?? $value, 0, 255);
                }
            } elseif (mb_strlen($value) >= 20) {
                $result[$field] = mb_substr($value, 0, 10000);
            }
        }

        return $result;
    }

    private function findTitle(array $lines): ?string
    {
        foreach (array_slice($lines, 0, 24) as $i => $line) {
            if (preg_match('/^(?:research\s+)?proposal\s*(?:title)?\s*:\s*(.+)$/iu', $line, $match)
                || preg_match('/^title\s*:\s*(.+)$/iu', $line, $match)) {
                $title = trim($match[1]);
                // Common PDF layout: a long title wraps onto the next line.
                if (isset($lines[$i + 1])
                    && !preg_match('/^(?:research field|research area|keywords?|abstract|submitted by|department)\b/iu', $lines[$i + 1])
                    && mb_strlen($lines[$i + 1]) >= 12
                    && mb_strlen($title) < 135) {
                    $title .= ' '.trim($lines[$i + 1]);
                }
                return trim($title);
            }
        }
        // Avoid guessing from headers. A title can always be entered by the student.
        return null;
    }
}
