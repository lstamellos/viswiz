# Frontend rendering scale (2026-12)

The 2.0.41 reference table (`docs/STABILIZATION_ACCEPTANCE_2.0.41.md`) predates the
bounded renderers. Measured on main by `tests/e2e/performance-budgets.spec.js`
(Chromium CI, 2026-12-03, single run, not percentiles):

| Dataset | Size | Render (ms) | Search (ms) | DOM elements | Output bytes |
| --- | ---: | ---: | ---: | ---: | ---: |
| Line rows | 1,000 | 58 | — | 2,003 | 153,404 |
| Line rows | 10,000 | 26 | — | 3 | 64,504 |
| Line rows | 50,000 | 24 | — | 3 | 66,773 |
| Graph, ~1.5 edges/node | 100 | 51 | 30 | 1,635 | 216,779 |
| Graph, ~1.5 edges/node | 500 | 34 | 64 | 1,285 | 208,760 |
| Graph, ~1.5 edges/node | 1,000 | 62 | 51 | 2,535 | 416,548 |
| Graph, ~1.5 edges/node | 5,000 | 264 | 67 | 12,535 | 2,099,436 |

Why it stays bounded:

- Line/area: min/max bucket sampling (at most ~1,800 path points) keeps spikes; point
  markers are drawn only up to 1,500 points.
- Scatter: SVG up to 1,500 points, a single canvas above that.
- Pie/bar: row paging (200 / 80–120 categories per page).
- Graph: the graph runtime limits what it mounts at once.

The spec now **fails** if these properties regress: line ≥10k rows must stay at or
under 3,500 elements and 500 KB of markup, scatter at 50k must stay on canvas, a
5k-node graph must stay at or under 40,000 elements and 6 MB, and the documented
soft time budgets (5,000 ms render, 1,200 ms graph search) apply.

Not done, by design: Web Worker layout and WebGL. Current numbers do not justify the
extra runtime or a new dependency; revisit if graphs well beyond 5k nodes are needed.
