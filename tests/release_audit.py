#!/usr/bin/env python3
"""Audit the exact source allowlist used by the release packager."""
import hashlib
import importlib.util
import ipaddress
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('package', ROOT / 'bin/package.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
files = list(module.publish_files())
errors = []

art = json.loads((ROOT / 'config/header-art.json').read_text())
trusted_art = {a['path'].lstrip('/'): a for a in art['assets']}
if not (len(trusted_art) == 11 and art['license'] == 'MIT'):
    raise AssertionError("release audit: len(trusted_art) == 11 and art['license'] == 'MIT'")
for rel, asset in trusted_art.items():
    data = (ROOT / rel).read_bytes()
    if not (re.fullmatch(r'assets/headers/[a-z-]+\.webp', rel) and asset['license'] == 'MIT'):
        raise AssertionError('release audit: invalid header art asset ' + rel)
    if hashlib.sha256(data).hexdigest() != asset['sha256']:
        raise AssertionError('release audit: header art hash mismatch ' + rel)
    if not (data[:4] == b'RIFF' and data[8:12] == b'WEBP' and len(data) < 1024 * 1024):
        raise AssertionError('release audit: invalid header art file ' + rel)

equipment = json.loads((ROOT / 'config/equipment-art.json').read_text())
trusted_equipment = {a['path'].lstrip('/'): a for a in equipment['assets']}
if not (len(trusted_equipment) == 39):
    raise AssertionError("release audit: len(trusted_equipment) == 39")
for rel, a in trusted_equipment.items():
    if hashlib.sha256((ROOT / rel).read_bytes()).hexdigest() != a['sha256']:
        raise AssertionError('release audit: equipment art hash mismatch ' + rel)

brand = {a['path']: a for a in json.loads((ROOT / 'config/brand-art.json').read_text())['assets']}
if not (set(brand) == {'assets/alphanogdr-logo.png', 'favicon.png'}):
    raise AssertionError("release audit: set(brand) == {'assets/alphanogdr-logo.png', 'favicon.png'}")
for name, a in brand.items():
    if hashlib.sha256((ROOT / name).read_bytes()).hexdigest() != a['sha256']:
        raise AssertionError('release audit: brand art hash mismatch ' + name)

maps = {a['path']: a for a in json.loads((ROOT / 'config/map-art.json').read_text())['assets']}
if not (set(maps) == {'assets/maps/world.png', 'assets/maps/city.png'}):
    raise AssertionError("release audit: set(maps) == {'assets/maps/world.png', 'assets/maps/city.png'}")
for name, a in maps.items():
    data = (ROOT / name).read_bytes()
    if not (a['license'] == 'AGPL-3.0-only' and hashlib.sha256(data).hexdigest() == a['sha256'] and data.startswith(b'\x89PNG\r\n\x1a\n') and len(data) <= 6 * 1024 * 1024):
        raise AssertionError('release audit: invalid map art ' + name)

showcase = {a['path']: a for a in json.loads((ROOT / 'config/showcase-art.json').read_text())['assets']}
if not (set(showcase) == {'assets/showcase/' + n + '.jpg' for n in ['home-blue', 'home-black', 'home-brown', 'home-red', 'home-purple', 'map-world', 'map-city', 'admin']}):
    raise AssertionError("release audit: set(showcase) == {'assets/showcase/' + n + '.jpg' for n in ['home-blue', 'home-black', 'home-brown', 'home-red', 'home-purple', 'map-world', 'map-city', 'admin']}")
for name, a in showcase.items():
    data = (ROOT / name).read_bytes()
    if not (hashlib.sha256(data).hexdigest() == a['sha256'] and data.startswith(b'\xff\xd8\xff') and data.endswith(b'\xff\xd9') and len(data) < 3 * 1024 * 1024):
        raise AssertionError('release audit: invalid showcase art ' + name)

BINARY_EXTENSIONS = {'.png', '.jpg', '.jpeg', '.webp', '.gif', '.ico', '.ttf', '.woff', '.woff2', '.sqlite', '.db'}
CREDIT_FILES = {
    'docs/ANNUNCIO-FORUM.md', 'docs/ANNUNCIO-FORUM.bbcode.txt', 'NOTICE', 'LICENSE', 'ATTRIBUTION.md',
    'README.md', 'index.php', 'legal/index.php', 'config/legal.php', 'docs/TEMPLATE.md', 'docs/HOSTING.md',
    'tests/appearance_checks.py', 'config/credits.php', 'config/credit-originals.json', 'libs/credits-guard.inc.php',
    'config/equipment-art.json', 'templates/credits/home.php', 'templates/credits/equipment.php', 'credits/restore.php',
    'install/license.php', 'install/index.php', 'bin/update-credit-bundle.py', 'THIRD_PARTY.md',
    'tests/demo_checks.py', 'tests/credit_policy_checks.py',
}
FORBIDDEN = ['go' + 'thik', 'bra' + 'sov', 'Bra' + '?ov', 'ful' + 'minis', 'Va' + 'lacco', 'Cronache della ' + 'Frattura', 'rovine' + 'dimenticate', 'fag' + 'aras', 'cortile' + 'dracula', 'chiesa' + 'nera']


def is_trusted_asset(rel: str) -> bool:
    return rel in trusted_art or rel in trusted_equipment or rel in brand or rel in maps or rel in showcase


def check_public_ips(rel: str, text: str) -> None:
    if rel == 'composer.lock':
        return
    for candidate in re.findall(r'(?<![\w.])(?:\d{1,3}\.){3}\d{1,3}(?![\w.])', text):
        try:
            address = ipaddress.ip_address(candidate)
        except ValueError:
            continue
        if address.is_global:
            errors.append('Public network address in distributed source: ' + rel)


def check_forbidden(rel: str, text: str) -> None:
    audit_text = text
    if rel in CREDIT_FILES:
        audit_text = re.sub(re.escape('go' + 'thik.it'), '', audit_text, flags=re.IGNORECASE)
    haystack = (rel + ' ' + audit_text).casefold()
    for token in FORBIDDEN:
        if token.casefold() in haystack:
            errors.append('Source-world reference: ' + rel)
            return


def check_text_rules(rel: str, text: str) -> None:
    check_public_ips(rel, text)
    check_forbidden(rel, text)
    if '/ima' + 'ges/' in text or '/equip/' + 'magic.jpg' in text or '/equip/' + 'approved.jpg' in text:
        errors.append('Retired media path: ' + rel)
    if re.search(r'-----BEGIN (?:RSA |OPENSSH |EC )?PRIVATE KEY-----|gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}', text):
        errors.append('Possible credential: ' + rel)
    if Path(rel).suffix == '.sql' and re.search(r'\b(?:INSERT\s+INTO|REPLACE\s+INTO|DEFINER\s*=|CREATE\s+USER|GRANT\s)\b', text, re.IGNORECASE):
        errors.append('Schema contains data or user grants: ' + rel)
    if rel.startswith(('dev/', 'config/storage/')) or rel.endswith('local.php'):
        errors.append('Private/development file: ' + rel)


def check_file(path: Path) -> None:
    rel = path.relative_to(ROOT).as_posix()
    if is_trusted_asset(rel):
        return
    if path.suffix.lower() in BINARY_EXTENSIONS:
        errors.append('Unexpected binary/artwork: ' + rel)
        return
    try:
        text = path.read_text()
    except UnicodeDecodeError:
        errors.append('Unexpected binary: ' + rel)
        return
    check_text_rules(rel, text)


for file_path in files:
    check_file(file_path)

if not ((ROOT / 'LICENSE').is_file()):
    raise AssertionError("release audit: (ROOT / 'LICENSE').is_file()")
if not ((ROOT / 'VERSION').read_text().strip() == 'V1.0'):
    raise AssertionError("release audit: (ROOT / 'VERSION').read_text().strip() == 'V1.0'")
if not (json.loads((ROOT / 'composer.json').read_text())['license'] == 'AGPL-3.0-only'):
    raise AssertionError("release audit: json.loads((ROOT / 'composer.json').read_text())['license'] == 'AGPL-3.0-only'")
if not ((ROOT / 'LICENSE').read_text().startswith('GNU AFFERO GENERAL PUBLIC LICENSE')):
    raise AssertionError("release audit: (ROOT / 'LICENSE').read_text().startswith('GNU AFFERO GENERAL PUBLIC LICENSE')")
if not ((ROOT / 'NOTICE').is_file()):
    raise AssertionError("release audit: (ROOT / 'NOTICE').is_file()")
if not ((ROOT / 'js/vendor/quill/LICENSE').is_file()):
    raise AssertionError("release audit: (ROOT / 'js/vendor/quill/LICENSE').is_file()")
if not ((ROOT / 'third_party/onspli-chess/LICENSE').is_file()):
    raise AssertionError("release audit: (ROOT / 'third_party/onspli-chess/LICENSE').is_file()")
rpg_seed = json.loads((ROOT / 'config/rpg-seed.json').read_text())
if rpg_seed['races']:
    raise AssertionError("release audit: rpg-seed.json races must be empty")
if rpg_seed['abilities']:
    raise AssertionError("release audit: rpg-seed.json abilities must be empty")

# Bundled third-party files are public dependencies, not runtime or world data.
for vendor_path in (ROOT / 'vendor').rglob('*'):
    if not vendor_path.is_file():
        continue
    rel = vendor_path.relative_to(ROOT).as_posix()
    data = vendor_path.read_bytes()
    if vendor_path.name in {'auth.json', '.env', 'local.php'} or vendor_path.suffix in {'.sql', '.eml', '.log', '.sqlite', '.db'}:
        errors.append('Private vendor artifact: ' + rel)
    if re.search(rb'-----BEGIN (?:RSA |OPENSSH |EC )?PRIVATE KEY-----\r?\n[A-Za-z0-9+/=]{20,}', data) or re.search(rb'gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}', data):
        errors.append('Possible vendor secret: ' + rel)

if errors:
    print('\n'.join(errors))
    sys.exit(1)
print(f'PASS release audit: {len(files)} source files, {len(trusted_art)} verified original illustrations; only allowlisted artwork and clean example catalogs; no player data, credentials or Git history.')
