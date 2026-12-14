"""Fails when a Python file under tools/ has a one- or two-letter variable or parameter (AI.md, rule 7)."""
import ast
import pathlib
import sys

ALLOWED = {"id", "_"}
problems = []
for path in sorted(pathlib.Path(__file__).parent.glob("*.py")):
    for node in ast.walk(ast.parse(path.read_text(encoding="utf-8"))):
        name = node.id if isinstance(node, ast.Name) and isinstance(node.ctx, ast.Store) else node.arg if isinstance(node, ast.arg) else None
        if name is not None and len(name) < 3 and name not in ALLOWED:
            problems.append(f"{path.name}:{node.lineno} {name}")
print("\n".join(problems) or "ok: every name says what it holds")
sys.exit(1 if problems else 0)
