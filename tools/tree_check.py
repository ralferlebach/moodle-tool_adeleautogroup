#!/usr/bin/env python3
"""Every path the workflows and CI scripts call is in the git tree of the commit (re-audit
2026120101, N01: tests/integration/ci/*.sh were referenced but never committed - hidden by an
unanchored .gitignore rule).

  python3 tools/tree_check.py [REPO_DIR]

Reads the paths of the repository that .github/workflows/*.yml, .github/scripts/*.sh and
tests/integration/*.sh refer to (with or without the "plugin/" checkout prefix) and checks each
against `git ls-files` of HEAD: a file must be tracked, a directory must contain tracked files.
Also lists tracked files that .gitignore would ignore (a fresh `git add -A` would drop them).
Exit 1 on any missing path.
"""
import os
import re
import subprocess
import sys

root = sys.argv[1] if len(sys.argv) > 1 else '.'
files = subprocess.run(['git', '-C', root, 'ls-files'], capture_output=True, text=True, check=True).stdout.split('\n')
tracked = set(f for f in files if f)
dirs = set()
for f in tracked:
    parts = f.split('/')
    for i in range(1, len(parts)):
        dirs.add('/'.join(parts[:i]))

sources = []
for d, pattern in (('.github/workflows', r'\.ya?ml$'), ('.github/scripts', r'\.sh$'), ('tests/integration', r'\.sh$')):
    full = os.path.join(root, d)
    if os.path.isdir(full):
        sources += [os.path.join(d, n) for n in sorted(os.listdir(full)) if re.search(pattern, n)]

ref = re.compile(r'(?<![A-Za-z0-9_./$-])(?:plugin/)?((?:\.github|tests|tools|classes|db|lang|templates|amd|cli)/'
                 r'[A-Za-z0-9_./-]*[A-Za-z0-9_-])')
missing = []
checked = 0
for src in sources:
    for n, line in enumerate(open(os.path.join(root, src), encoding='utf-8'), 1):
        if line.lstrip().startswith('#'):
            continue
        for m in ref.finditer(line):
            path = m.group(1)
            # A pattern for directories ("tests/load/" in a list of forbidden paths), not a call.
            if line[m.end():m.end() + 1] == '/' or '*' in path:
                continue
            checked += 1
            if path not in tracked and path not in dirs:
                missing.append(f'{src}:{n}: {path}')
ignored = subprocess.run(['git', '-C', root, 'ls-files', '-ci', '--exclude-standard'], capture_output=True, text=True).stdout.split()
print(f'tree check: {len(sources)} files, {checked} path references, {len(missing)} missing')
for m in missing:
    print('MISSING ' + m)
for f in ignored:
    print('TRACKED BUT IGNORED (a fresh git add -A would drop it): ' + f)
sys.exit(1 if missing else 0)
