#!/usr/bin/env python3
"""Telepítés: python -m pip install PyMuPDF
Használat: python szamla_anonimizalo.py szamlak.txt
Próba:     python szamla_anonimizalo.py szamlak.txt --limit 1

Kimenet: a TXT melletti pdf almappa. Kizárólag a VEVŐ alatti
adatmezőt törli. Az eredeti PDF-et nem menti le külön.
A megoldás a mellékelt mintával azonos elrendezésű, szöveges PDF-ekre való.
A kitakarás határait a VEVŐ, Fizetési mód és Megnevezés feliratok adják.
A digitális aláírás mezője nem akadályozza a feldolgozást; az eredeti
digitális aláírás érvényessége a módosított másolatban nem marad meg.
"""
import argparse
import csv
import io
import re
import sys
import tempfile
from collections import Counter
from pathlib import Path
from urllib.parse import urlsplit
from urllib.request import Request, urlopen

try:
    import pymupdf as fitz
except ImportError:
    raise SystemExit('Hiányzik a PyMuPDF. Telepítés: python -m pip install PyMuPDF')

def buyer_rectangle(page, labels):
    if len(labels) != 1:
        raise ValueError('Nem azonosítható egyértelműen a VEVŐ mező.')
    label = labels[0]
    tables = [r for r in page.search_for('Megnevezés')
              if r.x0 < page.rect.width / 2 and r.y0 > label.y1 + 15]
    payments = [r for r in page.search_for('Fizetési mód:')
                if r.x0 > label.x1 and abs(r.y0-label.y0) < 70]
    if not tables or len(payments) != 1:
        raise ValueError('A vevőmező határai nem azonosíthatók (Fizetési mód / Megnevezés).')
    bottom = min(r.y0 for r in tables) - 8
    rect = fitz.Rect(label.x0 - 2, label.y1 + 1, payments[0].x0 - 18, bottom)
    if rect.width < 100 or not 15 < rect.height < 240:
        raise ValueError('A vevőmező mérete nem értelmezhető biztonságosan.')
    if not page.get_textbox(rect).strip():
        raise ValueError('Nincs olvasható vevőadat a kijelölt területen.')
    # Ne legyen a mező szélén félbevágott szöveg.
    for word in page.get_text('words'):
        r = fitz.Rect(word[:4])
        if r.intersects(rect) and not rect.contains(r):
            raise ValueError('Szöveg nyúlik túl a vevőmező határán.')
    return rect


def characters(page, excluded=None):
    result = []
    for block in page.get_text('rawdict')['blocks']:
        for line in block.get('lines', []):
            for span in line['spans']:
                for char in span['chars']:
                    rect = fitz.Rect(char['bbox'])
                    if excluded is None or not rect.intersects(excluded):
                        result.append((char['c'], *(round(v, 2) for v in rect)))
    return Counter(result)


def anonymize(data):
    with fitz.open(stream=data, filetype='pdf') as doc:
        if doc.needs_pass:
            raise ValueError('Jelszóval védett PDF.')
        if doc.embfile_count() or doc.xref_xml_metadata():
            raise ValueError('Beágyazott fájl vagy XML-adat: külön ellenőrzés szükséges.')
        targets = {}
        before = []
        for index, page in enumerate(doc):
            if page.rotation or abs(page.rect.width - 595.28) > 2 or abs(page.rect.height - 841.89) > 2:
                raise ValueError('Eltérő oldalméret vagy elforgatás.')
            if any(w.field_type != fitz.PDF_WIDGET_TYPE_SIGNATURE
                   for w in (page.widgets() or [])):
                raise ValueError('Űrlapmezőt tartalmazó PDF: külön ellenőrzés szükséges.')
            labels = page.search_for('VEVŐ:')
            rect = None
            if labels:
                rect = buyer_rectangle(page, labels)
                # Képes / szkennelt vevőblokkra ezt a szöveges módszert ne alkalmazzuk.
                if any(fitz.Rect(im['bbox']).intersects(rect) for im in page.get_image_info()):
                    raise ValueError('Kép található a vevőadatok területén.')
                targets[index] = rect
            before.append(characters(page, rect))
        if not targets or 0 not in targets:
            raise ValueError('Az első oldalon nem található a várt VEVŐ mező.')
        for index, rect in targets.items():
            page = doc[index]
            page.add_redact_annot(rect, fill=(0, 0, 0), cross_out=False)
            # Valódi szövegtörlés; az egyéb képek és vektorelemek változatlanok.
            page.apply_redactions(images=0, graphics=0, text=0)
        # Teljes újraírás, nem növekményes mentés. A már nem hivatkozott
        # objektumok és a korábbi tartalom nem kerülnek a kimenetbe.
        output = doc.tobytes(garbage=4, deflate=True, clean=True)
    with fitz.open(stream=output, filetype='pdf') as check:
        if len(check) != len(before):
            raise ValueError('Az oldalszám megváltozott.')
        for index, page in enumerate(check):
            rect = targets.get(index)
            if rect and page.get_textbox(rect).strip():
                raise ValueError('A vevőadatok törlésének ellenőrzése sikertelen.')
            old = sorted(before[index].elements())
            new = sorted(characters(page, rect).elements())
            if len(old) != len(new) or any(a[0] != b[0] or any(abs(x-y) > 0.05 for x,y in zip(a[1:], b[1:])) for a,b in zip(old,new)):
                raise ValueError('A kitakaráson kívüli szöveg vagy annak pozíciója megváltozott.')
    return output


def read_rows(path):
    raw = path.read_bytes()
    # A számunkra fontos URL-ek és számlaszámok mindhárom kódolásban azonosak.
    for encoding in ('utf-8-sig', 'utf-16', 'mac_roman'):
        try:
            text = raw.decode(encoding)
            break
        except UnicodeError:
            continue
    rows = []
    for line, row in enumerate(csv.reader(io.StringIO(text), delimiter='\t'), 1):
        if not row or not any(field.strip() for field in row):
            continue
        url = row[-1].strip()
        if url.casefold() == 'nincs számla':
            print(f'[{row[0].strip()}] Nincs számla, kihagyva.')
            continue
        if urlsplit(url).scheme.lower() not in ('http', 'https'):
            if not rows and line == 1:
                continue  # fejléc
            raise ValueError(f'A(z) {line}. sor utolsó oszlopa nem HTTP(S) URL.')
        name = re.sub(r'[^A-Za-z0-9_.-]+', '_', row[0].strip()).strip('._')
        rows.append((line, name or f'szamla_{len(rows)+1:03d}', url))
    if not rows:
        raise ValueError('Nem található PDF URL a TXT-ben.')
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('txt', type=Path, help='Tabulátorral tagolt TXT; URL az utolsó oszlopban.')
    parser.add_argument('--limit', type=int, help='Csak az első N számla feldolgozása.')
    args = parser.parse_args()
    if args.limit is not None and args.limit < 1:
        parser.error('--limit értéke legalább 1 legyen.')
    source = args.txt.resolve()
    try:
        rows = read_rows(source)
    except (OSError, ValueError) as exc:
        parser.exit(1, f'Hiba: {exc}\n')
    if args.limit:
        rows = rows[:args.limit]
    folder = source.parent / 'pdf'
    folder.mkdir(exist_ok=True)
    failures = 0
    for index, (line, name, url) in enumerate(rows, 1):
        destination = folder / f'{name}_anonimizalt.pdf'
        print(f'[{name}] Feldolgozás...', flush=True)
        try:
            if destination.exists():
                raise ValueError('A kimeneti fájl már létezik; nem írom felül.')
            request = Request(url, headers={'User-Agent': 'InvoiceRedactor/1.0'})
            with urlopen(request, timeout=60) as response:
                data = response.read(50 * 1024 * 1024 + 1)
            if len(data) > 50 * 1024 * 1024:
                raise ValueError('A PDF nagyobb 50 MB-nál.')
            if not data.lstrip().startswith(b'%PDF-'):
                raise ValueError('A letöltött tartalom nem PDF.')
            output = anonymize(data)
            with tempfile.NamedTemporaryFile(dir=folder, suffix='.tmp', delete=False) as temp:
                temporary = Path(temp.name)
                temp.write(output)
            try:
                temporary.replace(destination)
            finally:
                temporary.unlink(missing_ok=True)
            print(f'[{name}] Kész: {destination.name}', flush=True)
        except Exception as exc:
            failures += 1
            # Az URL titkos hozzáférési tokent tartalmazhat: ne kerüljön a naplóba.
            message = str(exc) if isinstance(exc, ValueError) else type(exc).__name__
            print(f'[{name}] HIBA: {message}', file=sys.stderr, flush=True)
    print(f'Elkészült: {len(rows)-failures}; hibás/kihagyott: {failures}. Mappa: {folder}')
    return 1 if failures else 0


if __name__ == '__main__':
    raise SystemExit(main())
