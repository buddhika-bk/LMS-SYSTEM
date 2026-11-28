import hashlib
import io
import re
import unicodedata

from pypdf import PdfReader
from pypdf.errors import PdfReadError

from .schemas import PageExtraction, TextbookExtraction

MAX_PDF_BYTES = 20 * 1024 * 1024
MAX_IMAGE_BYTES = 10 * 1024 * 1024
MAX_PAGES = 250
MAX_PAGE_TEXT = 9_000
MAX_PAGE_STREAM_BYTES = 4 * 1024 * 1024
PDF_SIGNATURE = re.compile(rb"^%PDF-[12]\.[0-9]")
MODEL_VERSION = "pdf-text-layer-v1"


class InvalidDocument(ValueError):
    pass


def extract_pdf(data: bytes) -> TextbookExtraction:
    if not 0 < len(data) <= MAX_PDF_BYTES or not PDF_SIGNATURE.match(data):
        raise InvalidDocument("Upload a readable PDF of at most 20 MB.")

    try:
        reader = PdfReader(io.BytesIO(data))
        if reader.is_encrypted:
            raise InvalidDocument("Remove the PDF's password protection before uploading it.")
        count = len(reader.pages)
    except (PdfReadError, RecursionError, KeyError, TypeError, IndexError, ValueError) as error:
        if isinstance(error, InvalidDocument):
            raise
        raise InvalidDocument("The PDF could not be read.") from error

    if not 1 <= count <= MAX_PAGES:
        raise InvalidDocument(f"Upload a PDF with 1–{MAX_PAGES} pages.")

    pages: list[PageExtraction] = []
    warnings: list[str] = []
    for page_number, page in enumerate(reader.pages, start=1):
        try:
            contents = page.get_contents()
            if contents is not None and len(contents.get_data()) > MAX_PAGE_STREAM_BYTES:
                warnings.append(f"Content on page {page_number} exceeds safe extraction limits.")
                pages.append(PageExtraction(page=page_number, text="", needsReview=True,
                                            extractionMethod="manual_review"))
                continue
            raw_text = unicodedata.normalize("NFC", page.extract_text())
        except (PdfReadError, RecursionError, KeyError, TypeError, IndexError, ValueError, OverflowError):
            warnings.append(f"Extraction failed on page {page_number}.")
            pages.append(PageExtraction(page=page_number, text="", needsReview=True,
                                        extractionMethod="manual_review"))
            continue

        text = "".join(c for c in raw_text if c.isprintable() or c in "\n\t\u200c\u200d").strip()
        if not any(c.isalnum() for c in text):
            warnings.append(f"Enter and verify text manually on page {page_number}, which has no readable text layer.")
            pages.append(PageExtraction(page=page_number, text="", needsReview=True,
                                        extractionMethod="manual_review"))
            continue
        truncated = len(text) > MAX_PAGE_TEXT
        if truncated:
            warnings.append(f"Compare the shortened text preview for page {page_number} with the PDF.")
        pages.append(PageExtraction(page=page_number, text=text[:MAX_PAGE_TEXT], needsReview=truncated,
                                    extractionMethod="text_layer"))

    return TextbookExtraction(checksum=hashlib.sha256(data).hexdigest(), pageCount=count,
                              pages=pages, warnings=warnings, modelVersion=MODEL_VERSION)


def check_handwriting_attachment(data: bytes) -> None:
    if not 0 < len(data) <= MAX_IMAGE_BYTES:
        raise InvalidDocument("Upload an answer attachment of at most 10 MB.")
    if not (data.startswith((b"\xff\xd8\xff", b"\x89PNG\r\n\x1a\n")) or PDF_SIGNATURE.match(data)):
        raise InvalidDocument("Answer attachments must be JPEG, PNG or PDF files.")
