"""Extract bounded, page-aware passages from approved uploads."""
import io
import re
import zipfile

from defusedxml import ElementTree
from pypdf import PdfReader


def pages(raw, extension):
    if extension == 'pdf':
        pdf = PdfReader(io.BytesIO(raw))
        if pdf.is_encrypted or len(pdf.pages) > 100:
            raise ValueError('Encrypted or oversized PDF')
        for i, page in enumerate(pdf.pages, 1):
            yield f'Page {i}', page.extract_text()
        return
    if extension == 'docx':
        with zipfile.ZipFile(io.BytesIO(raw)) as doc:
            if doc.getinfo('word/document.xml').file_size > 4_000_000:
                raise ValueError('Oversized DOCX')
            root = ElementTree.fromstring(doc.read('word/document.xml'))
            text = '\n\n'.join(''.join(t.text or '' for t in p.findall('.//{*}t'))
                               for p in root.findall('.//{*}p'))
    else:
        text = raw.decode('utf-8-sig')
    if '\x00' in text:
        raise ValueError('Invalid text')
    for i, part in enumerate(re.split(r'\n\s*\n|(?m:^\s*#{1,6} +)', text), 1):
        if part.strip():
            yield f'Section {i}', part


def chunks(raw, extension):
    seen = set()
    for location, text in pages(raw, extension):
        words = text.split()
        for pos in range(0, len(words), 90):
            passage = ' '.join(words[pos:pos+110])
            if len(passage) > 1800 or len(seen) >= 400:
                raise ValueError('Oversized document')
            if passage and passage not in seen:
                seen.add(passage)
                yield location, passage
            if pos + 110 >= len(words):
                break
    if not seen:
        raise ValueError('No readable text')
