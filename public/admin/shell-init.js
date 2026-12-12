/* Runs in <head>, before the page is painted (blocking on purpose, a few bytes): marks that scripts work (.js) and restores
   the slim-menu choice, so the menu never flashes open and then jumps. Storage may be blocked: guarded. */
document.documentElement.classList.add('js');
try { if (localStorage.getItem('adm-slim') === '1') document.documentElement.classList.add('is-slim'); } catch { /* private mode */ }
try { const t = localStorage.getItem('adm-theme'); if (t) document.documentElement.dataset.theme = t; } catch { /* private mode */ }
