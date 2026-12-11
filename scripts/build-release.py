#!/usr/bin/env python3
"""Build a signed update from the committed add-on files."""

import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
REPO = 'monstrousmg/eecms-mcp'
ASSET = 'mmg-eecms-release.zip'
FILE = re.compile(r'mmg_eecms/(?:(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\.php|release-public-key\.pem)\Z')


def git(*args):
    return subprocess.check_output(['git', '-C', str(ROOT), *args])


def add(zipped, path, contents):
    info = ZipInfo(path)
    info.compress_type = ZIP_DEFLATED
    info.external_attr = 0o100644 << 16
    zipped.writestr(info, contents)


def build(output, key, compatible):
    paths = git('ls-tree', '-r', '--name-only', 'HEAD', 'mmg_eecms').decode().splitlines()
    if not paths or any(not FILE.fullmatch(path) for path in paths):
        raise SystemExit('Commit the add-on first and keep the package limited to PHP and the release public key.')
    contents = {path: git('show', f'HEAD:{path}') for path in sorted(paths)}
    setup = contents['mmg_eecms/addon.setup.php'].decode()
    version = re.search(r"'version'\s*=>\s*'([0-9]+\.[0-9]+\.[0-9]+)'", setup).group(1)
    published_key = contents['mmg_eecms/release-public-key.pem']
    if subprocess.check_output(['openssl', 'pkey', '-in', str(key), '-pubout']) != published_key:
        raise SystemExit('The private key does not match the public key in this release.')
    output.mkdir(parents=True, exist_ok=True)
    archive = output / ASSET
    with ZipFile(archive, 'w') as zipped:
        for path, body in contents.items():
            add(zipped, path, body)
    manifest = output / 'mmg-eecms-manifest.json'
    manifest.write_text(json.dumps({
        'repository': REPO,
        'archive': ASSET,
        'version': version,
        'sha256': hashlib.sha256(archive.read_bytes()).hexdigest(),
        'schema_compatible': compatible,
    }, separators=(',', ':')) + '\n')
    subprocess.run(['openssl', 'dgst', '-sha256', '-sign', str(key), '-out',
                    str(output / 'mmg-eecms-manifest.sig'), str(manifest)], check=True)
    with ZipFile(output / f'mmg-expressionengine-mcp-{version}.zip', 'w') as manual:
        for path, body in contents.items():
            add(manual, path, body)
        add(manual, 'README.md', git('show', 'HEAD:README.md'))
        add(manual, 'LICENSE', git('show', 'HEAD:LICENSE'))
        add(manual, 'THIRD-PARTY-NOTICES.txt', git('show', 'HEAD:THIRD-PARTY-NOTICES.txt'))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path)
    parser.add_argument('--key', type=Path, required=True)
    parser.add_argument('--schema-compatible', action='store_true')
    arguments = parser.parse_args()
    build(arguments.output, arguments.key, arguments.schema_compatible)
