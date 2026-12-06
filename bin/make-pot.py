#!/usr/bin/env python3
"""Génère languages/mesgalleries.pot à partir des chaînes traduisibles (PHP et JavaScript).

Usage : python3 bin/make-pot.py   (depuis la racine de l'extension)
"""
import re, glob, os, datetime

DOMAIN = 'mesgalleries'
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
STR = r"'((?:[^'\\]|\\.)*)'"
SINGLE = re.compile(r"\b(__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*" + STR + r"\s*,\s*'" + DOMAIN + r"'\s*\)")
PLURAL = re.compile(r"\b_n\(\s*" + STR + r"\s*,\s*" + STR + r"\s*,[^;]*?'" + DOMAIN + r"'\s*\)")
TRANSLATORS = re.compile(r"/\*\s*translators:(.*?)\*/", re.S)

entries = {}

def add(msgid, ref, comment, plural=None):
    key = (msgid, plural)
    e = entries.setdefault(key, {'refs': [], 'comments': set()})
    e['refs'].append(ref)
    if comment:
        e['comments'].add(comment)

def unescape(s):
    return s.replace("\\'", "'").replace('\\\\', '\\')

def po(s):
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n') + '"'

files = sorted(glob.glob(os.path.join(ROOT, 'includes', '*.php'))) + [os.path.join(ROOT, 'mesgalleries.php')] + \
        sorted(glob.glob(os.path.join(ROOT, 'blocks', '**', '*.js'), recursive=True))
for path in files:
    rel = os.path.relpath(path, ROOT)
    text = open(path, encoding='utf-8').read()
    lines = text.split('\n')
    for n, line in enumerate(lines, 1):
        prev = '\n'.join(lines[max(0, n - 4):n])
        tc = TRANSLATORS.findall(prev)
        comment = 'translators:' + tc[-1].rstrip() if tc else ''
        for m in PLURAL.finditer(line):
            add(unescape(m.group(1)), f'{rel}:{n}', comment, unescape(m.group(2)))
        for m in SINGLE.finditer(line):
            add(unescape(m.group(2)), f'{rel}:{n}', comment)

out = [
    '# Copyright (C) %d Cédric Malvache' % datetime.date.today().year,
    '# This file is distributed under the GPL-2.0-or-later.',
    'msgid ""', 'msgstr ""',
    '"Project-Id-Version: MesGalleries\\n"',
    '"Report-Msgid-Bugs-To: https://github.com/cedlelensois-lang/MesGalleries/issues\\n"',
    '"POT-Creation-Date: %s\\n"' % datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%d %H:%M+0000'),
    '"MIME-Version: 1.0\\n"', '"Content-Type: text/plain; charset=UTF-8\\n"', '"Content-Transfer-Encoding: 8bit\\n"',
    '"Language: fr_FR\\n"', '"X-Domain: ' + DOMAIN + '\\n"', '',
]
for (msgid, plural), e in sorted(entries.items(), key=lambda kv: kv[1]['refs'][0]):
    for c in sorted(e['comments']):
        out.append('#. ' + c.strip())
    out.append('#: ' + ' '.join(e['refs'][:6]))
    if '%' in msgid:
        out.append('#, php-format')
    out.append('msgid ' + po(msgid))
    if plural:
        out += ['msgid_plural ' + po(plural), 'msgstr[0] ""', 'msgstr[1] ""']
    else:
        out.append('msgstr ""')
    out.append('')
os.makedirs(os.path.join(ROOT, 'languages'), exist_ok=True)
open(os.path.join(ROOT, 'languages', DOMAIN + '.pot'), 'w', encoding='utf-8').write('\n'.join(out))
print(f'{len(entries)} chaînes écrites dans languages/{DOMAIN}.pot')
