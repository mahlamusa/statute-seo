# SEO Score Chip

Compact status chip with a tiny circular progress indicator for SEO scores (0–100).

## Files
- `Score Chip.html` — demo + spec, viewable in a browser.
- `score-chip.jsx` — the component (`ScoreChip`, `SCORE_BANDS`, `scoreBand`).

## API
```jsx
<ScoreChip value={82} />          // 82 Good
<ScoreChip value={null} />        // — No data
<ScoreChip value={48} size="md" /> // 48 Poor, slightly larger
```

`size`: `"sm"` (16px ring, default) · `"md"` (18px) · `"lg"` (22px)

## Bands
| Range  | Label       | Tone         |
| ------ | ----------- | ------------ |
| 90–100 | Excellent   | deep green   |
| 70–89  | Good        | green        |
| 50–69  | Needs work  | gold         |
| 30–49  | Poor        | orange       |
| 0–29   | Critical    | red          |
| null   | No data     | gray         |

## CSS variables required
`--green`, `--gold`, `--red`, `--ink-3`, `--surface-2` (for the No-data band), plus the base `.score-chip` styles which are inlined in `Score Chip.html` and live in the parent project's `styles.css`.

## Integration
Tweak band thresholds in `SCORE_BANDS` to match your scoring engine. The component is presentation-only — pass the score from wherever you compute it.
