# CMS v0.0.2: instructions

Laravel 13 + MariaDB, no frontend framework. Planning docs live in the Claude Project "Iran Building Expo" (`claude/cms-*.md`); `docs/` here holds the repo copies.

- Develop on branch `claude`; the owner merges to `main`. Never claim unrun checks passed.
- No migration or new Composer dependency without the owner's approval of the data design / dependency.
- Records use one naming convention everywhere (`title, name, summary, content, url, icon, keywords, date, language`).
- Only the super admin writes template/view code; keep that permission non-assignable.
- All new CSS is driven by CSS variables (design tokens only).
- Keep it small: no extra logic, no abstractions nobody asked for.
- Panel screens: keep heights small so users scroll little; dialogs never exceed 100vh (they scroll inside); actions that do not need a new page work without reloading it.
