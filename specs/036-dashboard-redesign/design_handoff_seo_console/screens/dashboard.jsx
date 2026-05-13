// SEO Maestro — Dashboard screen
const Dashboard = ({ go }) => {
  const [tab, setTab] = React.useState("week");
  const trafficSeries = TRAFFIC_HISTORY;
  return (
    <div className="page fade-in">
      {/* Hero */}
      <div className="hero">
        <div>
          <div className="kicker"><Icon name="home" size={14} /> Overview · {new Date().toLocaleDateString("en", { month: "long", day: "numeric", year: "numeric" })}</div>
          <h1 className="h-display">Your site is <em>healthy.</em><br/>A few items need attention.</h1>
          <p style={{ fontSize: 15, color: "var(--ink-2)", maxWidth: 540, marginTop: 18, lineHeight: 1.6 }}>
            We audited <strong style={{ color: "var(--ink)" }}>{POSTS_AUDITED} pages</strong> in the last 24 hours.
            Overall health is up <strong style={{ color: "var(--green)" }}>+6 points</strong> this week — but five posts are missing meta descriptions and could use a quick pass.
          </p>
          <div className="row" style={{ marginTop: 22 }}>
            <button className="btn btn--accent" onClick={() => go("audit")}><Icon name="play" size={12}/> Run new audit</button>
            <button className="btn" onClick={() => go("audit")}>Review {ACTIONS.length} action items <Icon name="arrow-right" size={12}/></button>
          </div>
        </div>
        <div className="card card--lg" style={{ display: "grid", gridTemplateColumns: "auto 1fr", gap: 24, alignItems: "center" }}>
          <Ring value={SCORE} size={150} stroke={11} label="Health" />
          <div>
            <div className="eyebrow" style={{ marginBottom: 8 }}>Site Health Score</div>
            <div style={{ fontSize: 13.5, color: "var(--ink-2)", lineHeight: 1.55, marginBottom: 14 }}>
              Based on <strong style={{ color: "var(--ink)" }}>23 tracked posts</strong> across content, technical, and on-page signals.
            </div>
            <div className="grid-3" style={{ gap: 10 }}>
              <Stat n="18" label="Optimized" pct={78.3} tone="var(--green)" />
              <Stat n="5" label="Need meta" pct={21.7} tone="var(--gold)" />
              <Stat n="4" label="No keyword" pct={17.4} tone="var(--accent)" />
            </div>
          </div>
        </div>
      </div>

      {/* Action items + Trends */}
      <div className="grid" style={{ gridTemplateColumns: "1.4fr 1fr", gap: 22, marginBottom: 22 }}>
        <div className="card">
          <div className="card__head">
            <div>
              <div className="eyebrow">Up next</div>
              <h2 className="h2" style={{ marginTop: 4 }}>Action items, in priority</h2>
            </div>
            <button className="btn btn--sm">View all <Icon name="arrow-right" size={11}/></button>
          </div>
          <div className="audit-list">
            {ACTIONS.map((a, i) => (
              <div className="issue" key={i}>
                <div className={`issue__sev issue__sev--${a.sev}`}><Icon name={a.icon} size={16} /></div>
                <div>
                  <div className="issue__title">{a.title}</div>
                  <div className="issue__desc">{a.desc}</div>
                </div>
                <div className="row">
                  <Pill tone={a.sev === "critical" ? "red" : a.sev === "warn" ? "gold" : "blue"}>{a.count}</Pill>
                  <button className="btn btn--sm">Fix</button>
                </div>
              </div>
            ))}
          </div>
        </div>

        <div className="card">
          <div className="card__head">
            <div>
              <div className="eyebrow">Trends</div>
              <h2 className="h2" style={{ marginTop: 4 }}>Score & traffic</h2>
            </div>
            <div className="row" style={{ gap: 4, padding: 3, background: "var(--surface-2)", borderRadius: 10 }}>
              {["week", "month", "quarter"].map(t => (
                <button key={t} onClick={() => setTab(t)} className="btn btn--sm" style={{ background: tab===t?"var(--surface)":"transparent", border: 0, color: tab===t?"var(--ink)":"var(--ink-3)", fontWeight: tab===t?600:500, boxShadow: tab===t?"var(--shadow-sm)":"none" }}>{t}</button>
              ))}
            </div>
          </div>
          <div style={{ display: "flex", alignItems: "baseline", gap: 14, marginBottom: 6 }}>
            <div className="mono" style={{ fontSize: 32, fontWeight: 600, letterSpacing: "-0.03em" }}>{SCORE}</div>
            <DotPill tone="green"><Icon name="arrow-up" size={10}/> +6 this week</DotPill>
          </div>
          <Spark data={SCORE_HISTORY} w={420} h={68} tone="var(--accent)" />
          <div className="divider"/>
          <div style={{ display: "flex", alignItems: "baseline", gap: 14, marginBottom: 6 }}>
            <div className="mono" style={{ fontSize: 22, fontWeight: 600 }}>{trafficSeries[trafficSeries.length-1]} <span style={{ fontSize: 13, color: "var(--ink-3)", fontWeight: 500 }}>impressions/day</span></div>
            <DotPill tone="green"><Icon name="arrow-up" size={10}/> +18%</DotPill>
          </div>
          <Wave data={trafficSeries} h={36} color="var(--gold)" />
        </div>
      </div>

      {/* Posts table */}
      <div className="card">
        <div className="card__head">
          <div>
            <div className="eyebrow">All pages</div>
            <h2 className="h2" style={{ marginTop: 4 }}>Pages, by score</h2>
          </div>
          <div className="row">
            <button className="btn btn--sm"><Icon name="filter" size={11}/> Filter</button>
            <button className="btn btn--sm"><Icon name="search" size={11}/> Search</button>
          </div>
        </div>
        <table className="table">
          <thead>
            <tr>
              <th>Title</th><th>Focus keyword</th><th style={{ width: 100 }}>Score</th><th style={{ width: 90 }}>Trend</th><th style={{ width: 60 }}></th>
            </tr>
          </thead>
          <tbody>
            {RECENT_POSTS.map((p, i) => (
              <tr key={i}>
                <td>
                  <div style={{ fontWeight: 500, color: "var(--ink)" }}>{p.title}</div>
                  <div style={{ fontSize: 12, color: "var(--ink-3)" }} className="mono">{p.url}</div>
                </td>
                <td>{p.kw === "—" ? <span className="dim mono">—</span> : <Tag>{p.kw}</Tag>}</td>
                <td>
                  <div className="row" style={{ gap: 8 }}>
                    <div className="mono" style={{ fontWeight: 600, color: p.status==="good"?"var(--green)":p.status==="ok"?"var(--gold)":"var(--accent)", minWidth: 24 }}>{p.score}</div>
                    <div style={{ flex: 1, maxWidth: 60 }}><Bar value={p.score} tone={p.status==="good"?"var(--green)":p.status==="ok"?"var(--gold)":"var(--accent)"} /></div>
                  </div>
                </td>
                <td>
                  {p.trend === 0 ? <span className="dim mono">—</span> :
                    <span className="mono" style={{ color: p.trend > 0 ? "var(--green)" : "var(--accent)", fontWeight: 600, fontSize: 12.5 }}>
                      {p.trend > 0 ? "↑" : "↓"} {Math.abs(p.trend)}
                    </span>}
                </td>
                <td><button className="btn btn--sm btn--ghost"><Icon name="arrow-right" size={11}/></button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
};

const Stat = ({ n, label, pct, tone }) => (
  <div style={{ padding: "10px 12px", background: "var(--surface-2)", borderRadius: 10 }}>
    <div className="mono" style={{ fontWeight: 600, fontSize: 20, color: tone, letterSpacing: "-0.02em" }}>{n}</div>
    <div style={{ fontSize: 11.5, color: "var(--ink-3)", marginBottom: 6, letterSpacing: "-0.005em" }}>{label}</div>
    <Bar value={pct} tone={tone} />
  </div>
);

window.Dashboard = Dashboard;
