// SEO Maestro — Tools screens (404, Indexing, Robots, Migrations, Logs, Scheduled)
const ToolsRoot = () => {
  const [section, setSection] = React.useState("audit");
  const ITEMS = [
    { id: "audit", name: "Site Auditor", icon: "audit" },
    { id: "indexing", name: "Instant Indexing", icon: "bolt" },
    { id: "404", name: "404 Monitor", icon: "warn" },
    { id: "robots", name: "Robots.txt Editor", icon: "code" },
    { id: "migrations", name: "Migrations", icon: "refresh" },
    { id: "logs", name: "Logs", icon: "log" },
    { id: "scheduled", name: "Scheduled Actions", icon: "clock" },
  ];
  return (
    <div className="page fade-in">
      <div style={{ marginBottom: 24 }}>
        <div className="kicker"><Icon name="tools" size={14}/> Status & Tools</div>
        <h1 className="h-display" style={{ fontSize: 44 }}>System <em>health.</em></h1>
      </div>
      <div className="col-2">
        <div className="card" style={{ padding: 10, position: "sticky", top: 90, alignSelf: "start" }}>
          {ITEMS.map(it => (
            <button key={it.id} className={cx("subnav__item", section === it.id && "is-active")} onClick={() => setSection(it.id)}>
              <span className="row" style={{ gap: 10 }}><Icon name={it.icon} size={14}/>{it.name}</span>
            </button>
          ))}
        </div>
        <div>
          {section === "audit" && <Audit/>}
          {section === "indexing" && <InstantIndexingTool/>}
          {section === "404" && <FourOhFourTool/>}
          {section === "robots" && <RobotsTool/>}
          {section === "migrations" && <MigrationsTool/>}
          {section === "logs" && <LogsTool/>}
          {section === "scheduled" && <ScheduledTool/>}
        </div>
      </div>
    </div>
  );
};

const FourOhFourTool = () => {
  const [tab, setTab] = React.useState("logs");
  return (
    <div>
      <div className="tabs"><button className={cx("tab", tab==="logs"&&"is-active")} onClick={()=>setTab("logs")}>404 Logs</button><button className={cx("tab", tab==="settings"&&"is-active")} onClick={()=>setTab("settings")}>Settings</button></div>
      {tab === "logs" && <>
        <div className="grid-3" style={{ marginBottom: 18 }}>
          <div className="card"><div className="eyebrow">Total 404s</div><div className="mono" style={{ fontSize: 32, fontWeight: 600, color: "var(--accent)", letterSpacing: "-0.02em" }}>5</div></div>
          <div className="card"><div className="eyebrow">Active</div><div className="mono" style={{ fontSize: 32, fontWeight: 600, color: "var(--gold)", letterSpacing: "-0.02em" }}>4</div></div>
          <div className="card"><div className="eyebrow">Redirected</div><div className="mono" style={{ fontSize: 32, fontWeight: 600, color: "var(--green)", letterSpacing: "-0.02em" }}>1</div></div>
        </div>
        <div className="card" style={{ marginBottom: 18 }}>
          <div className="eyebrow" style={{ marginBottom: 12 }}>Top offenders</div>
          {FOUR_OH_FOURS.slice(0,4).map((r,i)=>(
            <div key={i} style={{ display: "flex", justifyContent: "space-between", padding: "8px 0", borderBottom: i<3?"1px dashed var(--line)":"0", alignItems: "center" }}>
              <div className="mono" style={{ fontSize: 12.5 }}>{r.uri}</div>
              <Pill tone="red">{r.hits} hits</Pill>
            </div>
          ))}
        </div>
        <div className="card" style={{ padding: 0 }}>
          <div className="row" style={{ padding: 14, gap: 8 }}>
            <input className="input" placeholder="Search by URI…" style={{ maxWidth: 240 }}/>
            <select className="select" style={{ maxWidth: 140 }}><option>Status</option></select>
            <select className="select" style={{ maxWidth: 140 }}><option>Sort by Hits</option></select>
          </div>
          <table className="table">
            <thead><tr><th>URI</th><th>Hits</th><th>Status</th><th>Redirect to</th><th>Created</th><th></th></tr></thead>
            <tbody>
              {FOUR_OH_FOURS.map((r,i)=>(
                <tr key={i}>
                  <td className="mono" style={{ fontSize: 12.5 }}>{r.uri}</td>
                  <td><Pill tone={r.hits>10?"red":"gold"}>{r.hits}</Pill></td>
                  <td><Pill tone={r.status==="redirected"?"green":r.status==="ignored"?"":"red"}>{r.status}</Pill></td>
                  <td className="mono dim" style={{ fontSize: 12 }}>{r.redirect}</td>
                  <td className="dim mono" style={{ fontSize: 12 }}>{r.created}</td>
                  <td><div className="row" style={{ gap: 4 }}><button className="btn btn--sm">Redirect</button><button className="btn btn--sm btn--ghost">Ignore</button></div></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </>}
      {tab === "settings" && <FourOhFourSettings />}
    </div>
  );
};

const InstantIndexingTool = () => {
  const [tab, setTab] = React.useState("submit");
  const [text, setText] = React.useState("http://mpmf.local/hello-world\nhttp://mpmf.local/local-seo-guide");
  return (
    <div>
      <div className="tabs">
        <button className={cx("tab", tab==="submit"&&"is-active")} onClick={()=>setTab("submit")}>Submit URLs</button>
        <button className={cx("tab", tab==="settings"&&"is-active")} onClick={()=>setTab("settings")}>Settings</button>
        <button className={cx("tab", tab==="history"&&"is-active")} onClick={()=>setTab("history")}>History</button>
      </div>
      {tab === "submit" && <div className="card">
        <div className="card__head"><div><div className="eyebrow">Tools / Instant Indexing</div><h2 className="h2" style={{ marginTop: 4 }}>Submit URLs to IndexNow</h2></div></div>
        <p style={{ color: "var(--ink-3)", fontSize: 13.5, marginTop: -10, marginBottom: 14 }}>Send URLs directly to Bing & Yandex. Up to 10,000 per submission.</p>
        <textarea className="input mono" rows="8" value={text} onChange={e=>setText(e.target.value)} style={{ fontSize: 13 }}/>
        <div className="row" style={{ justifyContent: "space-between", marginTop: 14 }}>
          <div className="dim mono" style={{ fontSize: 12.5 }}>{text.split("\n").filter(Boolean).length} URLs ready</div>
          <button className="btn btn--accent"><Icon name="bolt" size={12}/> Submit URLs</button>
        </div>
      </div>}
      {tab === "settings" && <IndexingSettings/>}
      {tab === "history" && <div className="card"><div className="eyebrow" style={{ marginBottom: 12 }}>Recent submissions</div>
        {[{u:"/local-seo-guide", t:"2h ago", s:"ok"},{u:"/indexnow-economics", t:"5h ago", s:"ok"},{u:"/schema-types", t:"1d ago", s:"ok"}].map((x,i)=>(
          <div key={i} style={{ display: "flex", justifyContent: "space-between", padding: "10px 0", borderBottom: i<2?"1px dashed var(--line)":"0" }}>
            <div className="mono" style={{ fontSize: 13 }}>{x.u}</div>
            <div className="row" style={{ gap: 10 }}><span className="dim mono" style={{ fontSize: 12 }}>{x.t}</span><Pill tone="green">{x.s}</Pill></div>
          </div>
        ))}
      </div>}
    </div>
  );
};

const RobotsTool = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Tools / Robots.txt Editor</div><h2 className="h2" style={{ marginTop: 4 }}>What crawlers see</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <pre className="code">{`# SEO Console will generate robots.txt automatically.
`}<span className="c-kw">User-Agent</span>{`: *
`}<span className="c-kw">Disallow</span>{`: /wp-admin/
`}<span className="c-kw">Allow</span>{`: /wp-admin/admin-ajax.php

`}<span className="c-kw">Sitemap</span>{`: `}<span className="c-str">http://mpmf.local/sitemap_index.xml</span></pre>
    <div className="row" style={{ justifyContent: "space-between", marginTop: 14 }}>
      <div className="dim" style={{ fontSize: 12.5 }}>Open <a className="mono" style={{ color: "var(--accent)" }}>robots.txt</a> to verify in browser.</div>
      <div className="row" style={{ gap: 8 }}><button className="btn btn--sm">Reset to default</button></div>
    </div>
  </div>
);

const MigrationsTool = () => (
  <div>
    <div className="card" style={{ marginBottom: 18 }}>
      <div className="card__head"><div><div className="eyebrow">Tools / Migrations</div><h2 className="h2" style={{ marginTop: 4 }}>Detected SEO plugins</h2></div><button className="btn btn--sm"><Icon name="refresh" size={11}/> Rescan</button></div>
      <div style={{ display: "grid", gridTemplateColumns: "auto 1fr auto", gap: 16, padding: 16, background: "var(--surface-2)", borderRadius: 12, alignItems: "center" }}>
        <div style={{ width: 44, height: 44, borderRadius: 10, background: "var(--accent)", color: "var(--accent-ink)", display: "grid", placeItems: "center", fontWeight: 700, fontFamily: "var(--serif)", fontStyle: "italic" }}>S</div>
        <div>
          <div className="row" style={{ gap: 8 }}><strong>SureRank</strong> <Pill tone="green">Active</Pill></div>
          <div className="dim" style={{ fontSize: 12.5, marginTop: 2 }}>Import SEO metadata (titles, descriptions, keywords, redirects) into SEO Console.</div>
        </div>
        <button className="btn btn--accent"><Icon name="refresh" size={12}/> Migrate</button>
      </div>
    </div>
    <div className="card">
      <div className="eyebrow" style={{ marginBottom: 14 }}>Migration history</div>
      {MIGRATIONS_HISTORY.map((m,i)=>(
        <div key={i} style={{ display: "grid", gridTemplateColumns: "auto 1fr auto", gap: 14, padding: "10px 0", borderBottom: i<MIGRATIONS_HISTORY.length-1?"1px dashed var(--line)":"0", alignItems: "center" }}>
          <div style={{ width: 8, height: 8, borderRadius: 50, background: m.count.startsWith("0")?"var(--ink-3)":"var(--green)" }}/>
          <div>
            <div style={{ fontWeight: 500 }}>{m.src}</div>
            <div className="dim mono" style={{ fontSize: 12 }}>{m.at}</div>
          </div>
          <div className="mono" style={{ fontSize: 12.5, color: "var(--ink-2)" }}>{m.count}</div>
        </div>
      ))}
    </div>
  </div>
);

const LogsTool = () => (
  <div className="card" style={{ padding: 0 }}>
    <div className="row" style={{ padding: 16, justifyContent: "space-between" }}>
      <div className="row" style={{ gap: 8 }}>
        <select className="select" style={{ maxWidth: 140 }}><option>All actions</option></select>
        <select className="select" style={{ maxWidth: 140 }}><option>All statuses</option></select>
        <input className="input mono" placeholder="Start → End date" style={{ maxWidth: 220 }}/>
      </div>
      <div className="row" style={{ gap: 8 }}><Toggle on={false}/><span className="dim" style={{ fontSize: 12.5 }}>Auto-refresh</span><button className="btn btn--sm"><Icon name="trash" size={11}/> Clean up</button></div>
    </div>
    <table className="table">
      <thead><tr><th>Action</th><th>Status</th><th>Time</th><th>Data</th></tr></thead>
      <tbody>
        {LOGS.map((l,i)=>(
          <tr key={i}>
            <td><span className="row" style={{ gap: 8 }}><Icon name={l.action==="Optimize"?"spark":l.action.includes("Audit")?"audit":l.action==="Migrate"?"refresh":"warn"} size={12}/>{l.action}</span></td>
            <td><Pill tone={l.status==="success"||l.status==="sent"?"green":l.status==="error"||l.status==="exceeded"?"red":l.status==="start"?"blue":"gold"}>{l.status}</Pill></td>
            <td className="dim mono" style={{ fontSize: 12 }}>{l.time}</td>
            <td className="mono" style={{ fontSize: 12, color: "var(--ink-2)" }}>{l.data}</td>
          </tr>
        ))}
      </tbody>
    </table>
  </div>
);

const ScheduledTool = () => (
  <div className="card" style={{ padding: 0 }}>
    <div className="row" style={{ padding: 16, justifyContent: "space-between" }}>
      <h2 className="h2">Scheduled actions</h2>
      <div className="row" style={{ gap: 8 }}><Toggle on={false}/><span className="dim" style={{ fontSize: 12.5 }}>Auto-refresh</span><button className="btn btn--sm"><Icon name="refresh" size={11}/></button></div>
    </div>
    <table className="table">
      <thead><tr><th>Job name</th><th>Status</th><th>Next run</th><th>Last result</th><th></th></tr></thead>
      <tbody>
        {SCHEDULED.map((s,i)=>(
          <tr key={i}>
            <td className="mono" style={{ fontSize: 12.5 }}>{s.name}</td>
            <td><Pill tone={s.status==="completed"?"green":s.status==="running"?"blue":s.status==="queued"?"gold":""}>{s.status}</Pill></td>
            <td className="dim mono" style={{ fontSize: 12 }}>{s.nextRun}</td>
            <td className="dim mono" style={{ fontSize: 12 }}>{s.lastResult}</td>
            <td><div className="row" style={{ gap: 6 }}><button className="btn btn--sm"><Icon name="play" size={10}/> Run now</button><button className="btn btn--sm btn--ghost" style={{ color: "var(--accent)" }}>Cancel</button></div></td>
          </tr>
        ))}
      </tbody>
    </table>
  </div>
);

window.ToolsRoot = ToolsRoot;
