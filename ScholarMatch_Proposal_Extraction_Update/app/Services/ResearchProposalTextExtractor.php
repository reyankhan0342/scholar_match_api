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
        $lines = preg_split('/\n+/u', $text) ?: [];
        $title = '';
        foreach (array_slice($lines, 0, 16) as $line) {
            $line = trim($line);
            if (mb_strlen($line) >= 12 && mb_strlen($line) <= 240
                && !preg_match('/^(abstract|summary|proposal|university|department|submitted|research)\s*:?$/iu', $line)) {
                $title = $line;
                break;
            }
        }
        $sections = [
            'abstract' => ['abstract', 'summary'],
            'research_objectives' => ['objectives?', 'research objectives?', 'aims?(?: and objectives?)?'],
            'research_methodology' => ['methodology', 'research methods?', 'methods?'],
            'expected_outcomes' => ['expected outcomes?', 'expected results?', 'anticipated outcomes?'],
        ];
        $result = [];
        if ($title !== '') {
            $result['title'] = $title;
        }
        foreach ($sections as $field => $headings) {
            $pattern = '(?:'.implode('|', $headings).')';
            $matches = [];
            if (preg_match('/(?:^|\n)\s*(?:\d+(?:\.\d+)*[.)]?\s*)?(?:'.$pattern.')\s*[:\-]?\s*\n?(.{0,9000}?)(?=\n\s*(?:\d+(?:\.\d+)*[.)]?\s*)?(?:abstract|summary|introduction|background|objectives?|research objectives?|aims?|methodology|research methods?|methods?|expected outcomes?|expected results?|conclusion|references|bibliography)\s*[:\-]?\s*(?:\n|$)|\z)/isu', $text, $matches)) {
                $value = trim($matches[1] ?? '');
                if (mb_strlen($value) >= 20) {
                    $result[$field] = mb_substr($value, 0, 10000);
                }
            }
        }
        if (preg_match('/(?:^|\n)\s*(?:key\s*words?|keywords?)\s*[:\-]\s*([^\n]{4,600})/iu', $text, $matches)) {
            $keywords = array_values(array_filter(array_map('trim', preg_split('/[,;]+/u', $matches[1]) ?: [])));
            $result['keywords'] = array_slice(array_map(fn ($w) => mb_substr($w, 0, 100), $keywords), 0, 30);
        }
        return $result;
    }
}
