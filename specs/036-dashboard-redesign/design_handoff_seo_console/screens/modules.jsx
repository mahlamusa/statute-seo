// SEO Maestro — Modules screen
const Modules = () => {
  const [mods, setMods] = React.useState(MODULES_BUILT_IN);
  const [ints, setInts] = React.useState(INTEGRATIONS);
  return (
    <div className="page fade-in">
      <div style={{ marginBottom: 28 }}>
        <div className="kicker"><Icon name="grid" size={14}/> Module library</div>
        <h1 className="h-display" style={{ fontSize: 44 }}>Pick your <em>modules</em>.</h1>
        <p style={{ color: "var(--ink-2)", maxWidth: 580, marginTop: 12, fontSize: 14.5 }}>Each module is a self-contained part of the SEO score. Toggle on what you need; everything else stays disabled.</p>
      </div>

      <div style={{ marginBottom: 14 }}>
        <div className="row" style={{ justifyContent: "space-between", marginBottom: 14 }}>
          <h2 className="h2">Built-in modules <span className="dim" style={{ fontWeight: 400 }}>· {mods.filter(m => m.on).length} of {mods.length} active</span></h2>
          <div className="row" style={{ gap: 8 }}>
            <button className="btn btn--sm"><Icon name="check" size={11}/> Enable all</button>
            <button className="btn btn--sm"><Icon name="x" size={11}/> Disable all</button>
          </div>
        </div>
        <div className="grid-3">
          {mods.map((m, i) => (
            <div key={m.id} className={cx("module", m.on && "is-on")}>
              <div className="module__head">
                <div className="module__icon" style={{ background: m.on ? "var(--accent-soft)" : "var(--surface-2)", color: m.on ? "var(--accent)" : "var(--ink-3)" }}>
                  <Icon name={m.icon} size={18} />
                </div>
                <Toggle on={m.on} onChange={(v) => setMods(arr => arr.map((x, j) => j === i ? { ...x, on: v } : x))} />
              </div>
              <div>
                <div className="module__name">{m.name} <Pill tone={m.plan === "Pro" ? "accent" : "green"}>{m.plan}</Pill></div>
                <div className="module__desc" style={{ marginTop: 4 }}>{m.desc}</div>
              </div>
              <div className="module__foot">
                <button className="btn btn--sm btn--ghost" style={{ padding: "4px 0" }}>Settings <Icon name="arrow-right" size={11}/></button>
                {m.on && <DotPill tone="green">Active</DotPill>}
              </div>
            </div>
          ))}
        </div>
      </div>

      <div className="divider" style={{ margin: "32px 0" }}/>
      <div className="row" style={{ justifyContent: "space-between", marginBottom: 14 }}>
        <h2 className="h2">Integrations <span className="dim" style={{ fontWeight: 400 }}>· detected on your site</span></h2>
      </div>
      <div className="grid-3">
        {ints.map((it, i) => (
          <div key={it.id} className="module">
            <div className="module__head">
              <div className="module__icon" style={{ background: it.on ? "var(--gold-soft)" : "var(--surface-2)", color: it.on ? "var(--gold)" : "var(--ink-3)" }}>
                <Icon name="plug" size={18}/>
              </div>
              <Toggle on={it.on} onChange={(v) => setInts(arr => arr.map((x, j) => j === i ? { ...x, on: v } : x))} />
            </div>
            <div>
              <div className="module__name">{it.name}</div>
              <div className="module__desc" style={{ marginTop: 4 }}>{it.desc}</div>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
};
window.Modules = Modules;
