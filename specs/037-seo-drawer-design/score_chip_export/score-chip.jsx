// SEO Score Chip — tiny ring + number + label, color-graded by band.
// Bands: 90+ Excellent · 70-89 Good · 50-69 Needs work · 30-49 Poor · <30 Critical · null = No data

const SCORE_BANDS = [
  { min: 90, label: "Excellent",  tone: "var(--green)", soft: "color-mix(in oklab, var(--green) 10%, transparent)" },
  { min: 70, label: "Good",       tone: "var(--green)", soft: "color-mix(in oklab, var(--green) 8%, transparent)" },
  { min: 50, label: "Needs work", tone: "var(--gold)",  soft: "color-mix(in oklab, var(--gold) 12%, transparent)" },
  { min: 30, label: "Poor",       tone: "#d97a2b",      soft: "color-mix(in oklab, #d97a2b 12%, transparent)" },
  { min: 0,  label: "Critical",   tone: "var(--red)",   soft: "color-mix(in oklab, var(--red) 12%, transparent)" },
];

const scoreBand = (v) =>
  v == null
    ? { label: "No data", tone: "var(--ink-3)", soft: "var(--surface-2)" }
    : SCORE_BANDS.find(b => v >= b.min);

const ScoreChip = ({ value, size = "sm" }) => {
  const b = scoreBand(value);
  const v = value == null ? 0 : Math.max(0, Math.min(100, value));
  const dim = size === "lg" ? 22 : size === "md" ? 18 : 16;
  const stroke = size === "lg" ? 3 : 2.5;
  const r = (dim - stroke) / 2;
  const c = 2 * Math.PI * r;
  const off = c * (1 - v / 100);
  return (
    <span className="score-chip" style={{
      background: b.soft,
      color: b.tone,
      borderColor: `color-mix(in oklab, ${b.tone} 28%, transparent)`
    }}>
      <span className="score-chip__ring" style={{ width: dim, height: dim }}>
        <svg width={dim} height={dim}>
          <circle cx={dim/2} cy={dim/2} r={r} stroke="currentColor" strokeOpacity="0.18" strokeWidth={stroke} fill="none"/>
          <circle cx={dim/2} cy={dim/2} r={r} stroke="currentColor" strokeWidth={stroke} fill="none"
            strokeLinecap="round" strokeDasharray={c} strokeDashoffset={off}
            transform={`rotate(-90 ${dim/2} ${dim/2})`}
            style={{ transition: "stroke-dashoffset 0.6s ease-out" }}/>
        </svg>
      </span>
      <span className="score-chip__num mono">{value == null ? "—" : value}</span>
      <span className="score-chip__lbl">{b.label}</span>
    </span>
  );
};

Object.assign(window, { ScoreChip, SCORE_BANDS, scoreBand });
