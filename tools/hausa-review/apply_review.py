"""
Applies a native speaker's corrections from the Hausa review workbook (made by
make_sheet.py) to the website dictionary (frontend/src/i18n/ha.ts) and the
e-mail/SMS dictionary (backend/lang/ha.json).

    python3 tools/hausa-review/apply_review.py reviewed.xlsx            # report only
    python3 tools/hausa-review/apply_review.py reviewed.xlsx --write    # report and apply

A row is applied when "Your correction" holds text that differs from the current
Hausa. A correction is refused, and the files are left as they are, when:
  - it drops, adds or renames a placeholder ({amount} on the website, :amount in e-mails);
  - the Hausa in the code has changed since the sheet was made (someone else edited it);
  - the English is no longer in the dictionary (the sheet is out of date).
Rows marked "Change" with no correction, and every note, are listed for a person to read.
Needs Python 3.10+ and openpyxl.
"""
from __future__ import annotations

import argparse
import json
import re
import sys
from dataclasses import dataclass, field
from pathlib import Path

from openpyxl import load_workbook

ROOT = Path(__file__).resolve().parents[2]
WEB_FILE = ROOT / 'frontend/src/i18n/ha.ts'
MAIL_FILE = ROOT / 'backend/lang/ha.json'

# Matches one dictionary line in ha.ts: 'English': 'Hausa', with either quote style.
ENTRY = re.compile(r"""^(?P<indent>\s*)(?P<key>'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")(?P<sep>\s*:\s*)(?P<value>'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")(?P<tail>,?\s*)$""")


def unquote(token: str) -> str:
    if token.startswith('"'):
        return json.loads(token)
    return token[1:-1].replace("\\'", "'").replace('\\\\', '\\')


def web_placeholders(text: str) -> list[str]:
    return sorted(re.findall(r'\{\w+\}', text))


def mail_placeholders(text: str) -> list[str]:
    return sorted(re.findall(r':[a-z_]+\b', text))


def tidy(correction: str, english: str) -> str:
    """Trims stray spaces but keeps a leading or trailing space the English needs (" (expired)")."""
    text = re.sub(r'[ \t]+', ' ', correction.replace('\r\n', '\n').replace('\u00a0', ' ')).strip()
    if english.startswith(' '):
        text = ' ' + text
    if english.endswith(' '):
        text += ' '
    return text


@dataclass
class Report:
    applied: list[tuple[str, str, str, str]] = field(default_factory=list)  # sheet, english, old, new
    refused: list[tuple[str, int, str, str]] = field(default_factory=list)  # sheet, row, english, reason
    unresolved: list[tuple[str, int, str]] = field(default_factory=list)  # marked Change, no correction
    notes: list[tuple[str, int, str, str]] = field(default_factory=list)
    reviewed: int = 0
    total: int = 0


def read_sheet(wb, name: str):
    ws = wb[name]
    headers = {str(c.value).strip(): c.column for c in ws[1] if c.value}
    needed = ['English', 'Hausa (current)', 'Is it right?', 'Your correction', 'Notes']
    missing = [h for h in needed if h not in headers]
    if missing:
        sys.exit(f'Sheet "{name}" is missing the column(s): {", ".join(missing)}. Was it made by make_sheet.py?')
    for row in range(2, ws.max_row + 1):
        get = lambda h: ws.cell(row=row, column=headers[h]).value  # noqa: E731
        english = get('English')
        if english is None:
            continue
        yield row, str(english), str(get('Hausa (current)') or ''), str(get('Is it right?') or '').strip(), get('Your correction'), get('Notes')


def review(sheet_name: str, rows, current: dict[str, str], placeholders, report: Report) -> dict[str, str]:
    changes: dict[str, str] = {}
    for row, english, sheet_hausa, verdict, correction, note in rows:
        report.total += 1
        if verdict.lower() in ('ok', 'change'):
            report.reviewed += 1
        if note and str(note).strip():
            report.notes.append((sheet_name, row, english, str(note).strip()))
        text = '' if correction is None else str(correction)
        if not text.strip():
            if verdict.lower() == 'change':
                report.unresolved.append((sheet_name, row, english))
            continue
        if english not in current:
            report.refused.append((sheet_name, row, english, 'this English text is no longer used; make a new sheet'))
            continue
        if current[english] != sheet_hausa:
            report.refused.append((sheet_name, row, english, f'the Hausa was changed since the sheet was made (now: "{current[english]}"); check by hand'))
            continue
        new = tidy(text, english)
        if placeholders(new) != placeholders(english):
            want = ' '.join(placeholders(english)) or 'none'
            got = ' '.join(placeholders(new)) or 'none'
            report.refused.append((sheet_name, row, english, f'placeholders must be exactly: {want} (correction has: {got})'))
            continue
        if new == current[english]:
            continue
        changes[english] = new
        report.applied.append((sheet_name, english, current[english], new))
    return changes


def load_web() -> tuple[list[str], dict[str, str]]:
    lines = WEB_FILE.read_text(encoding='utf-8').split('\n')
    entries = {}
    for line in lines:
        m = ENTRY.match(line)
        if m:
            entries[unquote(m['key'])] = unquote(m['value'])
    return lines, entries


def write_web(lines: list[str], changes: dict[str, str]) -> None:
    out = []
    for line in lines:
        m = ENTRY.match(line)
        if m and unquote(m['key']) in changes:
            line = f"{m['indent']}{m['key']}{m['sep']}{json.dumps(changes[unquote(m['key'])], ensure_ascii=False)}{m['tail']}"
        out.append(line)
    WEB_FILE.write_text('\n'.join(out), encoding='utf-8')


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('workbook', type=Path)
    parser.add_argument('--write', action='store_true', help='apply the corrections (without it, only report)')
    args = parser.parse_args()

    wb = load_workbook(args.workbook, read_only=False)
    report = Report()
    web_lines, web = load_web()
    mail = json.loads(MAIL_FILE.read_text(encoding='utf-8'))

    web_changes = review('Website', read_sheet(wb, 'Website'), web, web_placeholders, report)
    mail_changes = review('E-mails and SMS', read_sheet(wb, 'E-mails and SMS'), mail, mail_placeholders, report)

    print(f'Reviewed {report.reviewed} of {report.total} rows.')
    print(f'\nCorrections to apply: {len(report.applied)}')
    for sheet, english, old, new in report.applied:
        print(f'  [{sheet}] {english}\n      was: {old}\n      now: {new}')
    print(f'\nCorrections refused: {len(report.refused)}')
    for sheet, row, english, reason in report.refused:
        print(f'  [{sheet} row {row}] {english}\n      {reason}')
    print(f'\nMarked "Change" but no correction given: {len(report.unresolved)}')
    for sheet, row, english in report.unresolved:
        print(f'  [{sheet} row {row}] {english}')
    print(f'\nReviewer notes: {len(report.notes)}')
    for sheet, row, english, note in report.notes:
        print(f'  [{sheet} row {row}] {english}\n      note: {note}')

    if not args.write:
        print('\nNothing written (report only). Run again with --write to apply.')
        return
    if web_changes:
        write_web(web_lines, web_changes)
    if mail_changes:
        mail.update(mail_changes)
        MAIL_FILE.write_text(json.dumps(mail, ensure_ascii=False, indent=4) + '\n', encoding='utf-8')
    print(f'\nWritten: {len(web_changes)} website and {len(mail_changes)} e-mail corrections.')


if __name__ == '__main__':
    main()
