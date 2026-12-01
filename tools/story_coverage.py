#!/usr/bin/env python3
"""Story coverage T01-T25: every story has evidence and every reference exists (audit 01.12.2026).

    python3 tools/story_coverage.py [plugin-root]

Reads tests/stories.json. A reference names a PHPUnit test (the method in the file), an
integration scenario (scenario_<name>() in tests/integration/scenario.php), a Playwright test (a
title fragment in the spec), a Behat scenario (a fragment of its title) or a CI job. Exit code 1 on
a story without evidence or a reference that does not exist - a renamed or deleted test cannot
leave a story silently uncovered.
"""
import json
import re
import sys
from pathlib import Path


def main() -> int:
    root = Path(sys.argv[1] if len(sys.argv) > 1 else '.')
    stories = json.loads((root / 'tests/stories.json').read_text(encoding='utf-8'))
    problems = []
    for t in [f'T{i:02d}' for i in range(1, 26)]:
        refs = stories.get(t, [])
        if not refs:
            problems.append(f'{t}: no evidence')
        for ref in refs:
            kind, _, rest = ref.partition(':')
            if kind == 'integration':
                text = (root / 'tests/integration/scenario.php').read_text(encoding='utf-8')
                ok = re.search(rf'^function scenario_{rest.lower()}\(', text, re.M) is not None
            else:
                file, _, name = rest.partition('::')
                path = root / file
                if not path.is_file():
                    problems.append(f'{t}: {ref}: file missing')
                    continue
                text = path.read_text(encoding='utf-8')
                if kind == 'phpunit':
                    ok = re.search(rf'public function {re.escape(name)}\(', text) is not None
                elif kind == 'playwright':
                    ok = re.search(r"test\(\s*['`\"][^'`\"\n]*" + re.escape(name), text) is not None
                elif kind == 'behat':
                    ok = re.search(r'Scenario:.*' + re.escape(name), text) is not None
                elif kind == 'ci':
                    ok = re.search(rf'^  {re.escape(name)}:\s*$', text, re.M) is not None
                else:
                    ok = False
            if not ok:
                problems.append(f'{t}: {ref}: not found')
    extra = sorted(k for k in stories if not k.startswith('_') and not re.fullmatch(r'T(0[1-9]|1\d|2[0-5])', k))
    problems += [f'{k}: unknown story' for k in extra]
    for p in problems:
        print('FAIL', p)
    count = sum(len(v) for k, v in stories.items() if not k.startswith('_'))
    print(f'story coverage: 25 stories, {count} references, {len(problems)} problems')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main())
