#!/usr/bin/env python3
"""
AthenianKey · θωράκιση του admin πριν το ανέβασμα (τρέχει αυτόματα στο deploy workflow).

1. Βάζει Content-Security-Policy στο admin/index.html: εκτελούνται ΜΟΝΟ τα δικά μας scripts
   (τα inline ταυτοποιούνται με hash) και η βιβλιοθήκη του Supabase από το jsDelivr.
2. Βάζει Subresource Integrity (integrity="sha384-…") στα εξωτερικά scripts: αν το CDN
   παραβιαστεί και αλλάξει το αρχείο, ο browser αρνείται να το τρέξει.

Αλλάζει ΜΟΝΟ το αντίγραφο που ανεβαίνει (στον runner), όχι το repository.
Χρήση: python3 tools/harden.py admin/index.html
"""
import base64, hashlib, os, re, sys, urllib.request

path = sys.argv[1]
html = open(path, encoding="utf-8").read()

# 1. SRI για εξωτερικά scripts
def add_sri(m):
    tag, url = m.group(0), m.group(1)
    if "integrity=" in tag:
        return tag
    data = urllib.request.urlopen(url, timeout=30).read()
    sri = "sha384-" + base64.b64encode(hashlib.sha384(data).digest()).decode()
    print(f"SRI {url} -> {sri}")
    return tag.replace(f'src="{url}"', f'src="{url}" integrity="{sri}" crossorigin="anonymous"', 1)

if not os.environ.get("AK_NO_SRI"):        # μόνο για τοπικές δοκιμές χωρίς internet
    html = re.sub(r'<script[^>]*\bsrc="(https://[^"]+)"[^>]*>', add_sri, html)

# 2. CSP με τα hashes των inline scripts
hashes = []
for js in re.findall(r'<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>', html, flags=re.S | re.I):
    hashes.append("'sha256-" + base64.b64encode(hashlib.sha256(js.encode("utf-8")).digest()).decode() + "'")
csp = "; ".join([
    "default-src 'self'",
    "script-src 'self' https://cdn.jsdelivr.net " + " ".join(dict.fromkeys(hashes)),
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
    "font-src 'self' https://fonts.gstatic.com",
    "img-src 'self' data: blob: https:",
    "media-src 'self' data: blob:",
    "connect-src 'self' https://*.supabase.co wss://*.supabase.co",
    "frame-src 'self'",
    "worker-src 'self' blob:",
    "object-src 'none'",
    "base-uri 'none'",
    "form-action 'self'",
    "upgrade-insecure-requests",
])
meta = f'<meta http-equiv="Content-Security-Policy" content="{csp}">'
html = re.sub(r'\s*<meta http-equiv="Content-Security-Policy"[^>]*>', "", html)
html, n = re.subn(r'(<meta charset="utf-8">)', r'\1\n' + meta.replace("\\", "\\\\"), html, count=1, flags=re.I)
if n != 1:
    sys.exit("Δεν βρέθηκε <meta charset> στο " + path)
open(path, "w", encoding="utf-8").write(html)
print(f"CSP OK ({len(hashes)} inline scripts)")
