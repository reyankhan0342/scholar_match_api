# ScholarMatch Research Proposal Document Upload and Extraction

This update fits the **existing** `research-proposals` routes, `StudentResearchProposal` model and database. It does **not** replace the model, proposal CRUD controller, matching service, or routing. It has been syntax-checked with PHP 8.4, but not tested against your local MySQL or live Laravel API.

## 1. Install the PDF parser

From the real Laravel project root (`.../scholar_match_api/scholar_match_api`) run:

```bash
composer require smalot/pdfparser
```

Normal PDFs with selectable text are supported through `smalot/pdfparser`. DOCX is handled using PHP's `zip` and `dom` extensions (these should be enabled). Legacy `.doc` uploads are saved but **not** automatically extracted. Scanned/image-only PDFs require OCR, which is **not** included.

## 2. Install the complete files

Back up the current document controller first. Copy these extracted files into the Laravel project, preserving paths:

- `app/Services/ResearchProposalTextExtractor.php` (new)
- `app/Http/Controllers/Api/V1/StudentResearchProposalDocumentController.php` (replacement)

Then run:

```bash
php -l app/Services/ResearchProposalTextExtractor.php
php -l app/Http/Controllers/Api/V1/StudentResearchProposalDocumentController.php
php artisan optimize:clear
```

No database migration or extra API route is needed. The existing authenticated route `POST /api/v1/research-proposals/{id}/document` is reused. This patch raises its max upload size to **10 MB**; ensure the PHP configuration has `upload_max_filesize >= 10M` and `post_max_size > 10M`.

## 3. Flutter / API workflow

1. Authenticated student creates draft with `POST /api/v1/research-proposals`, e.g. `{"title":"My proposal (draft)","status":"draft"}`. Existing controller requires title. The draft title is only a placeholder for an authentic student-uploaded document, not an AI-generated claim.
2. Student picks a PDF/DOCX, then uploads multipart `file` to `POST /api/v1/research-proposals/{id}/document`, including the student's Sanctum Bearer token. This uses an existing route, not a new endpoint.
3. Backend stores the private file and returns `data.proposal` plus `data.extraction` with `status`, `message`, `extracted_text_length`, `suggested_fields`, `requires_student_review`.
4. Flutter populates an **editable review form** with `suggested_fields`. The student corrects title, abstract, keywords, objectives, methodology, etc. Fields not found must be entered manually. Do not auto-mark ready on upload.
5. Flutter sends `PUT /api/v1/research-proposals/{id}` with the reviewed fields and `status: "ready"` **only when the student confirms readiness**. The current matching service also validates research substance.
6. Choose university and selected proposal, then `POST /api/v1/universities/{university}/matching-professors` with `{"proposal_id":id}`. Only saved proposal fields feed matching; no PDF sent to OpenRouter directly.

### Example response

```json
{
  "success": true,
  "message": "Proposal document uploaded. Review the extracted details before saving.",
  "data": {
    "proposal": {"id": 4, "has_document": true},
    "extraction": {
      "status": "extracted",
      "message": "Review the extracted suggestions before saving the research proposal.",
      "extracted_text_length": 2385,
      "suggested_fields": {
        "title": "Sample title from the document",
        "abstract": "Sample abstract from the document ..."
      },
      "requires_student_review": true
    }
  }
}
```

That JSON is illustrative, **not** a real tested output. `suggested_fields` may be empty if the heading heuristic cannot recognize the proposal structure. The extractor does not invent research field, publications, professor details, or email addresses. For multi-column/complex PDFs, extraction can be imperfect.

## 4. Security and known limitations

- Document paths stay private on Laravel's `local` disk, and all view/download/delete methods check student ownership.
- File size is limited to 10 MB; Laravel MIME and original-extension validation apply.
- No source text is logged, sent to OpenRouter/Tavily, or automatically persisted as validated research information by the upload endpoint.
- The returned extracted suggestions exist only in the upload response, so Flutter should maintain the review form state until the student saves it. To enable resume later, add a separate draft-extraction schema after reviewing your requirements.
- PHP package `smalot/pdfparser` can struggle with scanned/complex PDFs; OCR is a future feature.
- This patch **does not** fix the separate `Research matching could not be completed` issue observed after a 135-second request; check `storage/logs/laravel.log` for its actual exception.
- This is a backend package. Flutter source was not provided, so Flutter code cannot be safely replaced without knowing the actual repository structure.
