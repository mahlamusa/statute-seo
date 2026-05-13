// SEO Maestro — shared components
const cx = (...c) => c.filter(Boolean).join(" ");

const Pill = ({ children, tone = "" }) => (
  <span className={cx("pill", tone && `pill--${tone}`)}>{children}</span>
);

const DotPill = ({ children, tone = "" }) => (
  <span className={cx("pill", "pill--dot", tone && `pill--${tone}`)}>{children}</span>
);

const Toggle = ({ on, onChange }) => (
  <button
    role="switch"
    aria-checked={on}
    className={cx("toggle", on && "is-on")}
    onClick={() => onChange && onChange(!on)}
  />
);

const Ring = ({ value, size = 140, stroke = 10, label = "Score", tone }) => {
  const r = (size - stroke) / 2;
  const c = 2 * Math.PI * r;
  const off = c * (1 - Math.max(0, Math.min(100, value)) / 100);
  const color = tone || (value >= 70 ? "var(--green)" : value >= 40 ? "var(--gold)" : "var(--accent)");
  return (
    <span className="ring" style={{ width: size, height: size }}>
      <svg width={size} height={size}>
        <circle cx={size / 2} cy={size / 2} r={r} stroke="var(--line)" strokeWidth={stroke} fill="none" />
        <circle cx={size / 2} cy={size / 2} r={r} stroke={color} strokeWidth={stroke} fill="none" strokeLinecap="round" strokeDasharray={c} strokeDashoffset={off} style={{ transition: "stroke-dashoffset 0.8s ease-out" }} />
      </svg>
      <span className="ring__num" style={{ fontSize: size * 0.32 }}>
        {value}
        <small>{label}</small>
      </span>
    </span>
  );
};

const Bar = ({ value, tone }) => (
  <div className="bar">
    <div className="bar__fill" style={{ width: `${value}%`, background: tone || "var(--accent)" }} />
  </div>
);

const Spark = ({ data, w = 200, h = 44, tone = "var(--accent)" }) => {
  const max = Math.max(...data, 1);
  const min = Math.min(...data, 0);
  const span = max - min || 1;
  const pts = data.map((v, i) => [(i / (data.length - 1)) * w, h - 4 - ((v - min) / span) * (h - 8)]);
  const d = pts.map((p, i) => (i === 0 ? `M${p[0]},${p[1]}` : `L${p[0]},${p[1]}`)).join(" ");
  const area = `${d} L${w},${h} L0,${h} Z`;
  return (
    <svg className="spark" width={w} height={h} viewBox={`0 0 ${w} ${h}`}>
      <defs>
        <linearGradient id={`g${tone.replace(/[^a-z]/gi, "")}`} x1="0" x2="0" y1="0" y2="1">
          <stop offset="0%" stopColor={tone} stopOpacity="0.18" />
          <stop offset="100%" stopColor={tone} stopOpacity="0" />
        </linearGradient>
      </defs>
      <path d={area} fill={`url(#g${tone.replace(/[^a-z]/gi, "")})`} />
      <path d={d} fill="none" stroke={tone} strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
};

// Wave bars (a la audio waveform) — orchestral metaphor
const Wave = ({ data, h = 64, color = "var(--accent)", muted = "var(--line-2)" }) => {
  const max = Math.max(...data, 1);
  const barW = 100 / data.length;
  return (
    <svg className="wave" viewBox={`0 0 100 ${h}`} preserveAspectRatio="none" height={h}>
      {data.map((v, i) => {
        const bh = Math.max(2, (v / max) * (h - 4));
        const y = (h - bh) / 2;
        const tone = v > 0 ? color : muted;
        return <rect key={i} x={i * barW + barW * 0.15} y={y} width={barW * 0.7} height={bh} fill={tone} rx="0.6" />;
      })}
    </svg>
  );
};

const Field = ({ label, hint, children }) => (
  <div className="field">
    <div className="field__label">
      {label}
      {hint && <small>{hint}</small>}
    </div>
    <div>{children}</div>
  </div>
);

const Tag = ({ children, onRemove }) => (
  <span style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "3px 8px", background: "var(--surface-2)", border: "1px solid var(--line)", borderRadius: 6, fontSize: 12, fontWeight: 500 }}>
    {children}
    {onRemove && (
      <button onClick={onRemove} style={{ color: "var(--ink-3)", display: "grid", placeItems: "center" }}>
        <Icon name="x" size={10} />
      </button>
    )}
  </span>
);

const Avatar = ({ initials = "AM" }) => <span className="rail__avatar">{initials}</span>;

Object.assign(window, { cx, Pill, DotPill, Toggle, Ring, Bar, Spark, Wave, Field, Tag, Avatar });
