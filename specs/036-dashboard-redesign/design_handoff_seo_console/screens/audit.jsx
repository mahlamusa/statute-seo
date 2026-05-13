// SEO Maestro — Audit screen
const Audit = () => {
  const [open, setOpen] = React.useState({ 0: true });
  const toggle = (k) => setOpen(s => ({ ...s, [k]: !s[k] }));
  return (
    <div className="page fade-in">
      <div className="row" style={{ justifyContent: "space-between", marginBottom: 28 }}>
        <div>
          <div className="kicker"><Icon name="audit" size={14}/> Site Auditor</div>
          <h1 className="h-display" style={{ fontSize: 44 }}>Full site <em>audit.</em></h1>
          <p style={{ color: "var(--ink-2)", maxWidth: 520, marginTop: 12, fontSize: 14.5 }}>Last audit completed <strong style={{ color: "var(--ink)" }}>2 hours ago</strong>. We scanned 34 posts and surfaced 5 issues worth your time.</p>
        </div>
        <button className="btn btn--accent"><Icon name="refresh" size={12}/> Run new audit</button>
      </div>

      <div className="grid-3" style={{ marginBottom: 28 }}>
        <div className="card" style={{ display: "grid", gridTemplateColumns: "auto 1fr", gap: 18, alignItems: "center" }}>
          <Ring value={29} size={108} stroke={9} label="Critical" tone="var(--red)" />
          <div>
            <div className="eyebrow">Site health</div>
            <div className="mono" style={{ fontSize: 28, fontWeight: 600, color: "var(--red)", letterSpacing: "-0.02em" }}>29<span style={{ color: "var(--ink-3)", fontSize: 16, fontWeight: 400 }}> / 100</span></div>
            <div style={{ fontSize: 12.5, color: "var(--ink-3)" }}>HTTPS + title issues drag the score</div>
          </div>
        </div>
        <div className="card">
          <div className="eyebrow">Average post</div>
          <div className="mono" style={{ fontSize: 28, fontWeight: 600, letterSpacing: "-0.02em" }}>{AVG_SCORE}<span style={{ color: "var(--ink-3)", fontSize: 16, fontWeight: 400 }}> / 100</span></div>
          <div style={{ marginTop: 14 }}><Spark data={SCORE_HISTORY} w={240} h={40} tone="var(--accent)"/></div>
        </div>
        <div className="card">
          <div className="eyebrow">Posts audited</div>
          <div className="mono" style={{ fontSize: 28, fontWeight: 600, letterSpacing: "-0.02em" }}>{POSTS_AUDITED}</div>
          <div className="row" style={{ marginTop: 14, gap: 6 }}>
            <Pill tone="green">0 good</Pill><Pill tone="gold">1 OK</Pill><Pill tone="red">33 poor</Pill>
          </div>
        </div>
      </div>

      <div className="card">
        <div className="card__head">
          <div>
            <div className="eyebrow">Findings</div>
            <h2 className="h2" style={{ marginTop: 4 }}>Issues found</h2>
          </div>
          <div className="row" style={{ gap: 8 }}>
            <Pill tone="red"><Icon name="warn" size={10}/> 2 critical</Pill>
            <Pill tone="gold"><Icon name="warn" size={10}/> 2 warnings</Pill>
            <Pill tone="blue">1 info</Pill>
          </div>
        </div>

        {[
          { key: "critical", label: "Critical issues", tone: "red", items: AUDIT_ISSUES.critical, desc: "Require immediate attention." },
          { key: "warn", label: "Warnings", tone: "gold", items: AUDIT_ISSUES.warn, desc: "Worth addressing soon." },
          { key: "info", label: "Suggestions", tone: "blue", items: AUDIT_ISSUES.info, desc: "Nice-to-have improvements." },
        ].map((g, i) => (
          <div key={g.key} style={{ marginBottom: 12, border: "1px solid var(--line)", borderRadius: "var(--radius)", overflow: "hidden", background: "var(--surface)" }}>
            <button onClick={() => toggle(i)} style={{ width: "100%", display: "grid", gridTemplateColumns: "auto 1fr auto auto", gap: 14, padding: "16px 18px", alignItems: "center", background: `var(--${g.tone}-soft)`, borderRadius: 0 }}>
              <div className={`issue__sev issue__sev--${g.key === "critical" ? "critical" : g.key === "warn" ? "warn" : "info"}`}><Icon name={g.key === "info" ? "log" : "warn"} size={16}/></div>
              <div style={{ textAlign: "left" }}>
                <div style={{ fontWeight: 600, color: `var(--${g.tone})` }}>{g.label}</div>
                <div style={{ fontSize: 12.5, color: "var(--ink-3)" }}>{g.desc}</div>
              </div>
              <Pill tone={g.tone}>{g.items.length}</Pill>
              <Icon name="chevron-down" size={14}/>
            </button>
            {open[i] && (
              <div style={{ padding: "4px 0" }}>
                {g.items.map((it, j) => (
                  <div key={j} style={{ padding: "14px 18px", borderTop: "1px solid var(--line)", display: "grid", gridTemplateColumns: "1fr auto", gap: 14, alignItems: "center" }}>
                    <div>
                      <div style={{ fontWeight: 500, fontSize: 14 }}>{it.title}</div>
                      <div style={{ fontSize: 12.5, color: "var(--ink-3)", marginTop: 2 }}>{it.desc}</div>
                    </div>
                    <button className="btn btn--sm">{it.action} <Icon name="arrow-right" size={11}/></button>
                  </div>
                ))}
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
};
window.Audit = Audit;
