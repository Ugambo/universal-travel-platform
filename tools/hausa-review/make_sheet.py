"""
Builds the Hausa review workbook for a native speaker from the website dictionary
(frontend/src/i18n/ha.ts) and the e-mail/SMS dictionary (backend/lang/ha.json).

    python3 tools/hausa-review/make_sheet.py Hausa-translation-review.xlsx

Needs Python 3.10+ and openpyxl. Apply the returned sheet with apply_review.py.
"""
import json, re, os, sys
from pathlib import Path
from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.worksheet.datavalidation import DataValidation
from openpyxl.formatting.rule import FormulaRule

ROOT = str(Path(__file__).resolve().parents[2])
FE = ROOT + '/frontend/src'
OUT = sys.argv[1] if len(sys.argv) > 1 else 'Hausa-translation-review.xlsx'

# ---- website dictionary (ha.ts) ----
src = open(FE + '/i18n/ha.ts', encoding='utf-8').read()
web = {}
pat = re.compile(r"""^\s*(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")\s*:\s*(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"),\s*$""", re.M)
def unq(single, double):
    if single is not None: return single.replace("\\'", "'").replace('\\\\', '\\')
    return json.loads('"' + double + '"')
for m in pat.finditer(src):
    web[unq(m.group(1), m.group(2))] = unq(m.group(3), m.group(4))
assert len(web) > 700, len(web)

# Where each phrase appears: friendly page names from source paths.
AREAS = [
    ('features/account/', 'Customer account'), ('features/bookings/', 'Bookings and quotations'),
    ('features/payments/', 'Payments'), ('features/visa/', 'Visa'), ('features/flights/', 'Flights'),
    ('features/hotels/', 'Hotels'), ('features/insurance/', 'Travel insurance'),
    ('features/auth/', 'Sign-in and registration'), ('app/PublicLayout', 'Header and footer'),
    ('features/public/Flights', 'Flights'), ('features/public/Hotel', 'Hotels'), ('features/public/Visa', 'Visa'),
    ('features/public/Insurance', 'Travel insurance'), ('features/public/Package', 'Tour packages'),
    ('features/public/Destination', 'Destinations'), ('features/public/catalogue', 'Tour packages'),
    ('features/public/Home', 'Home page'), ('features/public/Contact', 'Contact page'), ('features/public/About', 'About page'),
    ('features/public/Service', 'Services pages'), ('features/public/Book', 'Booking request form'),
    ('features/public/', 'Other public pages'), ('components/', 'Shared forms and messages'), ('i18n/', 'Language switcher'),
]
files = {}
for d, _, names in os.walk(FE):
    for n in names:
        p = os.path.join(d, n)
        if n.endswith(('.ts', '.tsx')) and '/test/' not in p and not p.endswith('i18n/ha.ts'):
            files[os.path.relpath(p, FE)] = open(p, encoding='utf-8').read()
def literal_forms(text):
    return {"'" + text.replace("'", "\\'") + "'", '"' + text + '"', '`' + text + '`', '>' + text + '<'}
def area_of(text):
    hits = []
    forms = literal_forms(text)
    for path, body in files.items():
        if any(f in body for f in forms):
            for prefix, name in AREAS:
                if path.startswith(prefix):
                    if name not in hits: hits.append(name)
                    break
    return ', '.join(hits[:3]) if hits else 'Shared (status names and labels)'
order = [a for _, a in AREAS]


CONTEXT = {
    '2–11 yrs': 'Hint under the "Children" box.',
    '12+ yrs': 'Hint under the "Adults" box.',
    'request form': 'Part of a link: "…use the [request form]".',
    'To track it online,': 'Full line: "To track it online, [create an account] with the same e-mail address and confirm it." The words in [ ] are a link.',
    'create an account': 'Link text inside: "To track it online, [create an account] with the same e-mail address…".',
    'with the same e-mail address and confirm it.': 'End of: "To track it online, [create an account] with the same e-mail address and confirm it."',
    ' (expired)': 'After a quotation date: "Valid until 1 March 2027 (expired)".',
    ' (lead)': 'After a traveller name: "Amina Bello (lead)" = the main traveller.',
    ' and shown to the customer once you confirm the booking': 'Staff screen only; English is fine here. You may skip this row.',
    ' · flexible dates': 'After travel dates: "1 Feb 2027 · flexible dates".',
    '(if applicable)': 'After a field label, e.g. "Visa number (if applicable)".',
    '+ authority fees': 'After a price: "₦50,000 + authority fees" (government visa fees are extra).',
    '+ stars': 'Filter choice: "3+ stars" means 3 stars or more.',
    '/ night': 'After a price: "₦45,000 / night".',
    '/ night (indicative)': 'After a price: "₦45,000 / night (indicative)" = an estimate, not final.',
    '2-letter code': 'Hint under a country box, e.g. NG for Nigeria.',
    '? The agency stops working on it. You can apply again later.': 'End of a question: "Withdraw your application for Saudi Umrah visa? The agency stops working on it…".',
    'Agency note:': 'Label before a message from the agency.',
    'Agency:': 'Label before the agency name.',
    'Amount outstanding:': 'Label before an amount still to pay.',
    'Insurer:': 'Label before the insurance company name.',
    'Note:': 'Label before a short note.',
    'Refunded so far:': 'Label before an amount already refunded.',
    'Response note:': 'Label before the customer\'s reply to a quotation.',
    'awaiting your answer': 'Shown next to a quotation the customer has not accepted or declined yet.',
    'born {date}': 'After a traveller name: "Amina Bello, born 4 May 1990".',
    'completed {date}': 'After a refund: "Refund ₦20,000, completed 3 Jan 2027".',
    'e.g. Spouse, Son': 'Example text inside the "Relationship" box for a saved traveller.',
    'lead': 'Small tag next to the main traveller\'s name.',
    'passport {number}': 'After a traveller name: "passport A•••1234".',
    'passport {number}, expires {date}': 'After a traveller name: "passport A•••1234, expires 2 June 2030".',
    'per policy': 'After a price: "₦15,000 per policy".',
    'per traveller': 'After a price: "₦15,000 per traveller".',
    'per traveller per day': 'After a price: "₦2,000 per traveller per day".',
    'prefers {airline}': 'In a flight request: "Lagos to Dubai, prefers Emirates".',
    'refunded {amount}': 'After a payment: "₦100,000 paid, refunded ₦20,000".',
    'sign in': 'Link text inside: "You can now [sign in]."',
    'to': 'Between two places or dates: "Lagos to Dubai".',
    'total, all passengers': 'After a fare: "₦850,000 total, all passengers".',
    '· checked': 'After a time: "Fares from Amadeus · checked 10:42".',
    '· from': 'Before a payment provider: "Payment ₦50,000 · from Paystack".',
    '· insurer': 'After a company name: "AXA Mansard · insurer".',
}

# ---- e-mail / SMS dictionary ----
mail = json.load(open(ROOT + '/backend/lang/ha.json', encoding='utf-8'))
MAILFILES = {
    'Modules/Bookings/Services/BookingNotifier.php': 'Booking e-mails',
    'Modules/Payments/Services/PaymentNotifier.php': 'Payment and refund e-mails',
    'Modules/Visa/Services/VisaNotifier.php': 'Visa e-mails',
    'Modules/Identity/Notifications/ResetPassword.php': 'Password reset e-mail',
    'Modules/Identity/Notifications/VerifyCustomerEmail.php': 'E-mail confirmation',
}
mailsrc = {name: open(ROOT + '/backend/app/' + f, encoding='utf-8').read() for f, name in MAILFILES.items()}
viewsrc = ''
for d, _, names in os.walk(ROOT + '/backend/resources/views'):
    for n in names: viewsrc += open(os.path.join(d, n), encoding='utf-8').read()
def mail_area(text):
    hits = [name for name, body in mailsrc.items() if ("'" + text.replace("'", "\\'") + "'") in body or ('"' + text + '"') in body]
    if not hits and text in viewsrc: hits = ['E-mail layout (all e-mails)']
    return ', '.join(hits) if hits else 'E-mails (shared wording)'

def keep(text):
    found = re.findall(r'\{\w+\}', text) + re.findall(r':[a-z_]+\b', text)
    return ' '.join(dict.fromkeys(found))

# ---- workbook ----
FONT = 'Arial'
thin = Side(style='thin', color='D0D5DD')
border = Border(left=thin, right=thin, top=thin, bottom=thin)
head_fill = PatternFill('solid', fgColor='0F4C81')
input_fill = PatternFill('solid', fgColor='FFF7D6')
wrap = Alignment(wrap_text=True, vertical='top')
wb = Workbook()

guide = wb.active
guide.title = 'How to review'
guide.sheet_view.showGridLines = False
rows = [
    ('Hausa translation review: website and e-mails', 'title'),
    ('', None),
    ('Why this review is needed', 'h'),
    ('All the Hausa text below was written without a native Hausa speaker. Please check every row before the agency switches the Hausa language on for customers.', None),
    ('', None),
    ('What to do on each row', 'h'),
    ('1. Read the English and the current Hausa.', None),
    ('2. In "Is it right?", choose OK if the Hausa is correct and natural, or Change if it is not.', None),
    ('3. If you chose Change, write the correct Hausa in "Your correction". Only the yellow columns are for you to fill in.', None),
    ('4. Use "Notes" for questions, or if the English itself is unclear.', None),
    ('5. Some rows are only part of a sentence or a short label. The "How it is shown" column gives the full line.', None),
    ('', None),
    ('Important rules', 'h'),
    ('• Keep every item listed in "Keep exactly", such as {amount}, {agency} or :reference, exactly as written, including the brackets or colon. The system puts the real value there (an amount, a name, a date). You may move it within the sentence.', None),
    ('• Please use the hooked letters ɓ, ɗ, ƙ, ƴ (and Ɓ, Ɗ, Ƙ, Ƴ) and the apostrophe in words like ma\'aikata.', None),
    ('• Keep it short where the English is short: many rows are button or menu labels with limited space.', None),
    ('• Address the customer politely (ku / -ku), as the current text does.', None),
    ('• Do not add promises the English does not make. For example, a "request" must not be translated as a confirmed booking.', None),
    ('', None),
    ('Sheets', 'h'),
    ('Website: every phrase a customer sees on the public website and in their account.', None),
    ('E-mails and SMS: the e-mails and text messages sent to customers who chose Hausa.', None),
    ('Progress: counts how many rows have been reviewed (it updates by itself).', None),
    ('', None),
    ('Example of a filled-in row', 'h'),
]
for i, (text, kind) in enumerate(rows, start=1):
    guide.merge_cells(start_row=i, start_column=1, end_row=i, end_column=2)
    c = guide.cell(row=i, column=1, value=text)
    c.font = Font(name=FONT, size=16 if kind == 'title' else 11, bold=kind in ('title', 'h'), color='0F4C81' if kind else '1F2937')
    c.alignment = Alignment(wrap_text=True, vertical='top')
    if kind is None and len(text) > 95: guide.row_dimensions[i].height = 15 * (len(text) // 95 + 1)
    if kind == 'title': guide.row_dimensions[i].height = 24
r = len(rows) + 1
ex = [('Where it appears', 'Customer account', False), ('English', 'Pay {amount} with {gateway}', False),
      ('How it is shown', 'Button, e.g. "Pay ₦50,000 with Paystack"', False), ('Hausa (current)', 'Biya {amount} ta {gateway}', False),
      ('Keep exactly', '{amount} {gateway}', False), ('Is it right?', 'Change', True),
      ('Your correction', 'Ku biya {amount} ta hanyar {gateway}', True),
      ('Notes', 'Example only: sounds more natural with "ta hanyar".', True)]
for k, (label, value, filled) in enumerate(ex):
    a_ = guide.cell(row=r + k, column=1, value=label); a_.font = Font(name=FONT, bold=True, color='FFFFFF'); a_.fill = head_fill; a_.border = border
    b_ = guide.cell(row=r + k, column=2, value=value); b_.font = Font(name=FONT, italic=True, color='475467'); b_.border = border
    if filled: b_.fill = input_fill
guide.column_dimensions['A'].width = 22
guide.column_dimensions['B'].width = 80
note = guide.cell(row=r + len(ex) + 1, column=1, value='Yellow cells = for the reviewer to fill in. Everything else is filled in by the system; please do not edit it.')
note.font = Font(name=FONT, size=10, italic=True, color='475467')
guide.merge_cells(start_row=r + len(ex) + 1, start_column=1, end_row=r + len(ex) + 1, end_column=2)
guide.page_setup.fitToWidth = 1; guide.page_setup.fitToHeight = 0; guide.sheet_properties.pageSetUpPr.fitToPage = True

HEAD = ['#', 'Where it appears', 'English', 'How it is shown', 'Hausa (current)', 'Keep exactly', 'Is it right?', 'Your correction', 'Notes']
WIDTH = [6, 24, 46, 34, 46, 14, 13, 44, 30]
def data_sheet(title, entries, where):
    ws = wb.create_sheet(title)
    for j, (h, w) in enumerate(zip(HEAD, WIDTH), start=1):
        c = ws.cell(row=1, column=j, value=h)
        c.font = Font(name=FONT, bold=True, color='FFFFFF'); c.fill = head_fill; c.border = border
        c.alignment = Alignment(wrap_text=True, vertical='center')
        ws.column_dimensions[c.column_letter].width = w
    items = sorted(entries.items(), key=lambda kv: (order.index(where(kv[0]).split(', ')[0]) if where(kv[0]).split(', ')[0] in order else 99, where(kv[0]), kv[0].lower()))
    for i, (en, hv) in enumerate(items, start=2):
        vals = [i - 1, where(en), en, CONTEXT.get(en), hv, keep(en), None, None, None]
        for j, v in enumerate(vals, start=1):
            c = ws.cell(row=i, column=j, value=v)
            c.font = Font(name=FONT, size=10); c.border = border; c.alignment = wrap
            if j >= 7: c.fill = input_fill
    last = len(items) + 1
    dv = DataValidation(type='list', formula1='"OK,Change"', allow_blank=True, showErrorMessage=True,
                        errorTitle='Choose OK or Change', error='Please choose OK or Change from the list.')
    ws.add_data_validation(dv); dv.add(f'G2:G{last}')
    ws.conditional_formatting.add(f'G2:G{last}', FormulaRule(formula=['$G2="OK"'], fill=PatternFill('solid', fgColor='DCFCE7')))
    ws.conditional_formatting.add(f'G2:G{last}', FormulaRule(formula=['$G2="Change"'], fill=PatternFill('solid', fgColor='FEE2E2')))
    ws.conditional_formatting.add(f'H2:H{last}', FormulaRule(formula=['AND($G2="Change",$H2="")'], fill=PatternFill('solid', fgColor='FCA5A5')))
    ws.freeze_panes = 'C2'
    ws.auto_filter.ref = f'A1:I{last}'
    ws.print_title_rows = '1:1'
    ws.page_setup.orientation = 'landscape'; ws.page_setup.fitToWidth = 1; ws.page_setup.fitToHeight = 0
    ws.sheet_properties.pageSetUpPr.fitToPage = True
    return ws, last

w_ws, w_last = data_sheet('Website', web, area_of)
m_ws, m_last = data_sheet('E-mails and SMS', mail, mail_area)

pr = wb.create_sheet('Progress')
pr.sheet_view.showGridLines = False
hdr = ['Sheet', 'Phrases', 'Reviewed', 'Marked OK', 'Marked Change', 'Change without a correction', 'Done']
for j, h in enumerate(hdr, start=1):
    c = pr.cell(row=1, column=j, value=h); c.font = Font(name=FONT, bold=True, color='FFFFFF'); c.fill = head_fill; c.border = border; c.alignment = wrap
for i, (name, last) in enumerate([('Website', w_last), ('E-mails and SMS', m_last)], start=2):
    s = f"'{name}'"
    vals = [name, f'=COUNTA({s}!C2:C{last})', f'=COUNTIF({s}!G2:G{last},"OK")+COUNTIF({s}!G2:G{last},"Change")',
            f'=COUNTIF({s}!G2:G{last},"OK")', f'=COUNTIF({s}!G2:G{last},"Change")',
            f'=COUNTIFS({s}!G2:G{last},"Change",{s}!H2:H{last},"")', f'=IF(B{i}=0,0,C{i}/B{i})']
    for j, v in enumerate(vals, start=1):
        c = pr.cell(row=i, column=j, value=v); c.font = Font(name=FONT, color='008000' if j in (2, 3, 4, 5, 6) else '000000'); c.border = border
    pr.cell(row=i, column=7).number_format = '0%'
tot = ['Total'] + [f'=SUM({col}2:{col}3)' for col in 'BCDEF'] + ['=IF(B4=0,0,C4/B4)']
for j, v in enumerate(tot, start=1):
    c = pr.cell(row=4, column=j, value=v); c.font = Font(name=FONT, bold=True); c.border = border
pr.cell(row=4, column=7).number_format = '0%'
pr.cell(row=6, column=1, value='These figures are counted from the "Is it right?" and "Your correction" columns of the other sheets. Nothing here needs to be typed.').font = Font(name=FONT, size=10, italic=True, color='475467')
for col, w in zip('ABCDEFG', (20, 11, 11, 12, 15, 18, 9)): pr.column_dimensions[col].width = w

pr.page_setup.orientation = 'landscape'; pr.page_setup.fitToWidth = 1; pr.page_setup.fitToHeight = 1; pr.sheet_properties.pageSetUpPr.fitToPage = True
wb.move_sheet('Progress', offset=-2)
wb.save(OUT)
print(len(web), 'website rows;', len(mail), 'e-mail rows ->', OUT)
