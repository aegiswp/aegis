# GitHub Actions — Aegis

| Workflow | File | Runs | Purpose |
|----------|------|------|---------|
| CI | `workflows/ci.yml` | push and PR | Forbidden paths, build, JS/CSS/type lint, PHPCS, unit tests, theme.json and required files |
| Spelling | `workflows/spelling.yml` | push and PR | Typos via `.typos.toml` |
| Accessibility | `workflows/accessibility.yml` | PR, weekly, manual | pa11y against a fresh WordPress install |
| Lighthouse | `workflows/lighthouse-ci.yml` | PR, weekly, manual | Lighthouse scores |
| WordPress compatibility | `workflows/wordpress-compat.yml` | PR, weekly, manual | WordPress 7.0 and latest on PHP 8.1 and 8.3 |
| Stale | `workflows/stale.yml` | daily | Close inactive issues and pull requests |
| Release | `workflows/release.yml` | tag `v*` | Build, validate, package and draft a GitHub Release |

## Cutting a release

1. Set the same version in `style.css`, `readme.txt` and `CHANGELOG.md`.
2. Tag `vX.Y.Z` on `main` and push the tag.
3. Review the draft release and publish it.
