// SEO Console — Post SEO editor side drawer
// Opened from the dashboard posts table. Five tabs: General, Social, Advanced, Schema, AI.

const EditorDrawer = ({ post, onClose }) => {
  const [tab, setTab] = React.useState("general");
  const [dirty, setDirty] = React.useState(false);

  // Local form state — in production wire to REST.
  const [g, setG] = React.useState({
    title: post?.title || "Join Our Team at Lisakhanya: Careers in Luxury Candle Making",
    desc: "Explore career opportunities with Lisakhanya, a leader in luxury scented candles. Join our team in Pietermaritzburg and ignite your passion!",
    kws: ["Lisakhanya careers", "candle making jobs", "Pietermaritzburg jobs"],
  });
  const [s, setS] = React.useState({
    ogTitle: "", ogDesc: "", ogImage: "", twTitle: "", twDesc: "", twImage: "", twCard: "summary_large_image",
  });
  const [adv, setAdv] = React.useState({
    canonical: "", noindex: true, nofollow: true, h1: "Careers at Lisakhanya", geo: "", pillar: true,
  });
  const [sch, setSch] = React.useState({ type: "Article" });
  const [ai, setAi] = React.useState({ status: "ready", suggTitle: g.title, suggDesc: g.desc });

  const onChange = setter => v => { setter(v); setDirty(true); };

  // Esc closes the drawer
  React.useEffect(() => {
    const k = e => e.key === "Escape" && onClose();
    window.addEventListener("keydown", k);
    return () => window.removeEventListener("keydown", k);
  }, [onClose]);

  const TABS = [
    { id: "general", label: "General", icon: "settings" },
    { id: "social", label: "Social", icon: "image" },
    { id: "advanced", label: "Advanced", icon: "code" },
    { id: "schema", label: "Schema", icon: "code" },
    { id: "ai", label: "AI", icon: "wand", badge: "Pro" },
  ];

  const score = SCORE; // placeholder — would compute per-post

  return (
    <div className="drawer-root">
      <div className="drawer-scrim" onClick={onClose}/>
      <aside className="drawer">
        {/* Header */}
        <header className="drawer__head">
          <div className="drawer__head-row">
            <button className="drawer__close" onClick={onClose} aria-label="Close drawer">
              <Icon name="x" size={16}/>
            </button>
            <div className="drawer__post">
              <div className="kicker" style={{ marginBottom: 6 }}>
                <Icon name="log" size={12}/> Post · post #{post?.id ?? 4218}
              </div>
              <h1 className="drawer__title">
                Editing <em>{post?.title || "Join Our Team at Lisakhanya"}</em>
              </h1>
              <a className="drawer__url mono" href="#" onClick={e => e.preventDefault()}>
                {post?.url || "/join-our-team/"}<Icon name="arrow-right" size={11}/>
              </a>
            </div>
            <div className="drawer__head-score">
              <Ring value={score} size={64} stroke={6} label=""/>
              <div>
                <div className="eyebrow">SEO score</div>
                <div className="drawer__head-score-meta">
                  <DotPill tone={score >= 70 ? "green" : score >= 40 ? "gold" : "red"}>{score >= 70 ? "Good" : score >= 40 ? "Needs work" : "Poor"}</DotPill>
                </div>
              </div>
            </div>
          </div>

          {/* Tabs */}
          <nav className="drawer__tabs" role="tablist">
            {TABS.map(t => (
              <button
                key={t.id}
                role="tab"
                aria-selected={tab === t.id}
                className={cx("drawer__tab", tab === t.id && "is-active")}
                onClick={() => setTab(t.id)}
              >
                <Icon name={t.icon} size={13}/>
                {t.label}
                {t.badge && <span className="drawer__tab-badge">{t.badge}</span>}
              </button>
            ))}
          </nav>
        </header>

        {/* Body */}
        <div className="drawer__body">
          {tab === "general" && <GeneralTab g={g} setG={onChange(setG)} />}
          {tab === "social" && <SocialTab s={s} setS={onChange(setS)} g={g} />}
          {tab === "advanced" && <AdvancedTab a={adv} setA={onChange(setAdv)} />}
          {tab === "schema" && <SchemaTab sch={sch} setSch={onChange(setSch)} g={g} />}
          {tab === "ai" && <AITab ai={ai} setAi={onChange(setAi)} apply={() => { setG(x => ({ ...x, title: ai.suggTitle, desc: ai.suggDesc })); setDirty(true); }} />}
        </div>

        {/* Footer */}
        <footer className="drawer__foot">
          <div className="drawer__foot-meta">
            {dirty
              ? <DotPill tone="gold"><Icon name="bolt" size={10}/> Unsaved changes</DotPill>
              : <DotPill tone="green"><Icon name="check" size={10}/> Saved 2m ago</DotPill>}
          </div>
          <div className="row">
            <button className="btn" onClick={onClose}>Close</button>
            <button className={cx("btn", dirty ? "btn--accent" : "btn--ghost")} disabled={!dirty} onClick={() => { setDirty(false); }}>
              <Icon name="check" size={12}/> Save changes
            </button>
          </div>
        </footer>
      </aside>
    </div>
  );
};

// ────────────────────────── GENERAL ──────────────────────────
const GeneralTab = ({ g, setG }) => {
  const titleLen = g.title.length;
  const descLen = g.desc.length;
  const ttlMax = 60, dscMax = 160;
  const ttlState = titleLen > ttlMax ? "over" : titleLen >= 40 ? "good" : "low";
  const dscState = descLen > dscMax ? "over" : descLen >= 120 ? "good" : "low";
  const addKw = e => {
    if (e.key === "Enter" && e.target.value && g.kws.length < 5) {
      setG({ ...g, kws: [...g.kws, e.target.value] });
      e.target.value = "";
    }
  };

  return (
    <div className="dtab fade-in">
      {/* SERP preview — hero card matching dashboard's card pattern */}
      <section className="dcard dcard--lg">
        <div className="dcard__head">
          <div>
            <div className="eyebrow">Search preview</div>
            <h2 className="dh2">How this page appears on Google</h2>
          </div>
          <button className="btn btn--sm"><Icon name="refresh" size={11}/> Mobile</button>
        </div>
        <div className="serp">
          <div className="serp__url mono">mpmf.local › join-our-team</div>
          <div className="serp__title">{g.title || "Untitled page"}</div>
          <div className="serp__desc">{g.desc || "No meta description set."}</div>
        </div>
      </section>

      {/* Title */}
      <section className="dcard">
        <div className="dcard__head">
          <div>
            <div className="eyebrow">Title tag</div>
            <h2 className="dh2">SEO title</h2>
          </div>
          <div className={cx("counter", `counter--${ttlState}`)}>
            <span className="mono">{titleLen}</span>
            <small>/ {ttlMax}</small>
          </div>
        </div>
        <input className="input" value={g.title} onChange={e => setG({ ...g, title: e.target.value })}/>
        <Meter value={Math.min(100, (titleLen / ttlMax) * 100)} tone={ttlState === "good" ? "var(--green)" : ttlState === "over" ? "var(--red)" : "var(--gold)"}/>
        <div className="hint">Use the focus keyword early. Avoid clickbait — Google rewrites <strong>61%</strong> of titles that don't match content.</div>
      </section>

      {/* Description */}
      <section className="dcard">
        <div className="dcard__head">
          <div>
            <div className="eyebrow">Meta description</div>
            <h2 className="dh2">Snippet copy</h2>
          </div>
          <div className={cx("counter", `counter--${dscState}`)}>
            <span className="mono">{descLen}</span>
            <small>/ {dscMax}</small>
          </div>
        </div>
        <textarea className="input" rows={3} value={g.desc} onChange={e => setG({ ...g, desc: e.target.value })}/>
        <Meter value={Math.min(100, (descLen / dscMax) * 100)} tone={dscState === "good" ? "var(--green)" : dscState === "over" ? "var(--red)" : "var(--gold)"}/>
      </section>

      {/* Focus keywords */}
      <section className="dcard">
        <div className="dcard__head">
          <div>
            <div className="eyebrow">Focus keywords</div>
            <h2 className="dh2">What this page should rank for</h2>
          </div>
          <span className="mono dim">{g.kws.length} / 5</span>
        </div>
        <div className="kw-input">
          {g.kws.map((k, i) => (
            <Tag key={i} onRemove={() => setG({ ...g, kws: g.kws.filter((_, j) => j !== i) })}>{k}</Tag>
          ))}
          {g.kws.length < 5 && <input className="kw-input__field" placeholder="Add keyword + Enter…" onKeyDown={addKw}/>}
        </div>
        <div className="kw-stats">
          {g.kws.map((k, i) => {
            const inTitle = g.title.toLowerCase().includes(k.toLowerCase());
            const inDesc = g.desc.toLowerCase().includes(k.toLowerCase());
            return (
              <div key={i} className="kw-stat">
                <span className="kw-stat__name">{k}</span>
                <span className={cx("kw-stat__sig", inTitle && "is-on")}><Icon name={inTitle ? "check" : "x"} size={10}/> Title</span>
                <span className={cx("kw-stat__sig", inDesc && "is-on")}><Icon name={inDesc ? "check" : "x"} size={10}/> Description</span>
                <span className="kw-stat__sig is-on"><Icon name="check" size={10}/> Body</span>
              </div>
            );
          })}
        </div>
      </section>
    </div>
  );
};

// ────────────────────────── SOCIAL ──────────────────────────
const SocialTab = ({ s, setS, g }) => {
  return (
    <div className="dtab fade-in">
      <section className="dcard dcard--lg">
        <div className="dcard__head">
          <div>
            <div className="eyebrow">Open Graph preview</div>
            <h2 className="dh2">When shared on Facebook & LinkedIn</h2>
          </div>
          <div className="row" style={{ gap: 4, padding: 3, background: "var(--surface-2)", borderRadius: 8 }}>
            {["fb", "tw"].map(k => (
              <button key={k} className="btn btn--sm" style={{ background: "var(--surface)", border: 0 }}>
                {k === "fb" ? "Facebook" : "X / Twitter"}
              </button>
            ))}
          </div>
        </div>
        <div className="og">
          <div className="og__img">
            <Icon name="image" size={20}/>
            <span>Drag image or paste URL</span>
            <small>1200 × 630 recommended</small>
          </div>
          <div className="og__body">
            <div className="og__domain mono">MPMF.LOCAL</div>
            <div className="og__title">{s.ogTitle || g.title}</div>
            <div className="og__desc">{s.ogDesc || g.desc}</div>
          </div>
        </div>
      </section>

      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">Open Graph</div><h2 className="dh2">Facebook & LinkedIn</h2></div></div>
        <Field label="OG title" hint="Defaults to SEO title">
          <input className="input" value={s.ogTitle} placeholder={g.title} onChange={e => setS({ ...s, ogTitle: e.target.value })}/>
        </Field>
        <Field label="OG description" hint="Defaults to meta description">
          <textarea className="input" rows={2} value={s.ogDesc} placeholder={g.desc} onChange={e => setS({ ...s, ogDesc: e.target.value })}/>
        </Field>
        <Field label="OG image URL" hint="1200 × 630 PNG or JPG">
          <input className="input" value={s.ogImage} placeholder="https://…" onChange={e => setS({ ...s, ogImage: e.target.value })}/>
        </Field>
      </section>

      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">X (Twitter)</div><h2 className="dh2">Card on X</h2></div></div>
        <Field label="Card type">
          <div className="seg">
            {[["summary", "Summary"], ["summary_large_image", "Large image"]].map(([v, l]) => (
              <button key={v} className={cx("seg__btn", s.twCard === v && "is-active")} onClick={() => setS({ ...s, twCard: v })}>{l}</button>
            ))}
          </div>
        </Field>
        <Field label="Twitter title"><input className="input" value={s.twTitle} placeholder={g.title} onChange={e => setS({ ...s, twTitle: e.target.value })}/></Field>
        <Field label="Twitter description"><textarea className="input" rows={2} value={s.twDesc} placeholder={g.desc} onChange={e => setS({ ...s, twDesc: e.target.value })}/></Field>
        <Field label="Twitter image"><input className="input" value={s.twImage} placeholder="https://…" onChange={e => setS({ ...s, twImage: e.target.value })}/></Field>
      </section>
    </div>
  );
};

// ────────────────────────── ADVANCED ──────────────────────────
const AdvancedTab = ({ a, setA }) => {
  return (
    <div className="dtab fade-in">
      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">Indexing</div><h2 className="dh2">How search engines see this page</h2></div></div>
        <Field label="Canonical URL" hint="Leave blank to use page URL">
          <input className="input mono" value={a.canonical} placeholder="https://mpmf.local/join-our-team/" onChange={e => setA({ ...a, canonical: e.target.value })}/>
        </Field>
        <Field label="Robots directives">
          <div className="rowcol">
            <label className="check">
              <input type="checkbox" checked={a.noindex} onChange={e => setA({ ...a, noindex: e.target.checked })}/>
              <span><strong>noindex</strong> <small>Hide from search engines</small></span>
            </label>
            <label className="check">
              <input type="checkbox" checked={a.nofollow} onChange={e => setA({ ...a, nofollow: e.target.checked })}/>
              <span><strong>nofollow</strong> <small>Don't pass link equity</small></span>
            </label>
          </div>
        </Field>
      </section>

      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">On-page</div><h2 className="dh2">Content signals</h2></div></div>
        <Field label="H1 tag" hint="The on-page headline; usually matches the title">
          <input className="input" value={a.h1} onChange={e => setA({ ...a, h1: e.target.value })}/>
        </Field>
        <Field label="Geo target" hint="Region this page is most relevant to">
          <input className="input" value={a.geo} placeholder="e.g. United States, California" onChange={e => setA({ ...a, geo: e.target.value })}/>
        </Field>
        <Field label="Pillar content" hint="Mark hub pages so internal linking favours them">
          <Toggle on={a.pillar} onChange={v => setA({ ...a, pillar: v })}/>
        </Field>
      </section>

      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">Redirects</div><h2 className="dh2">If this URL changes</h2></div></div>
        <Field label="Old URL"><input className="input mono" placeholder="/old-path/"/></Field>
        <Field label="Redirect type">
          <select className="select"><option>301 — Permanent</option><option>302 — Temporary</option><option>307 — Temporary (preserve method)</option></select>
        </Field>
        <button className="btn btn--sm" style={{ marginTop: 8 }}><Icon name="plus" size={11}/> Add redirect rule</button>
      </section>
    </div>
  );
};

// ────────────────────────── SCHEMA ──────────────────────────
const SchemaTab = ({ sch, setSch, g }) => {
  const TYPES = ["Article", "BlogPosting", "Product", "FAQ", "HowTo", "Recipe", "Event", "LocalBusiness"];
  const jsonld = {
    "@context": "https://schema.org",
    "@type": sch.type,
    name: g.title,
    description: g.desc,
    url: "http://mpmf.local/join-our-team/",
  };

  return (
    <div className="dtab fade-in">
      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">Structured data</div><h2 className="dh2">Tell Google what this page is</h2></div></div>
        <Field label="Schema type" hint="Markup type for this content">
          <select className="select" value={sch.type} onChange={e => setSch({ ...sch, type: e.target.value })}>
            {TYPES.map(t => <option key={t}>{t}</option>)}
          </select>
        </Field>
        <Field label="Article section" hint="The category this article belongs to"><input className="input" placeholder="Careers"/></Field>
        <Field label="Published date"><input className="input mono" placeholder="2024-08-12"/></Field>
        <Field label="Author"><input className="input" placeholder="Lisakhanya Team"/></Field>
      </section>

      <section className="dcard dcard--code">
        <div className="dcard__head">
          <div>
            <div className="eyebrow">Output</div>
            <h2 className="dh2">JSON-LD preview</h2>
          </div>
          <div className="row">
            <DotPill tone="green"><Icon name="check" size={10}/> Valid</DotPill>
            <button className="btn btn--sm"><Icon name="code" size={11}/> Copy</button>
          </div>
        </div>
        <pre className="code">
{`<script type=`}<span className="c-str">"application/ld+json"</span>{`>
{
  `}<span className="c-kw">"@context"</span>{`: `}<span className="c-str">"https://schema.org"</span>{`,
  `}<span className="c-kw">"@type"</span>{`: `}<span className="c-str">"{sch.type}"</span>{`,
  `}<span className="c-kw">"name"</span>{`: `}<span className="c-str">"{g.title}"</span>{`,
  `}<span className="c-kw">"description"</span>{`: `}<span className="c-str">"{g.desc}"</span>{`,
  `}<span className="c-kw">"url"</span>{`: `}<span className="c-str">"http://mpmf.local/join-our-team/"</span>{`
}
</script>`}
        </pre>
      </section>
    </div>
  );
};

// ────────────────────────── AI ──────────────────────────
const AITab = ({ ai, setAi, apply }) => {
  const [busy, setBusy] = React.useState(false);
  const generate = () => {
    setBusy(true);
    setAi({ ...ai, status: "queued" });
    setTimeout(() => { setBusy(false); setAi({ ...ai, status: "ready", suggTitle: ai.suggTitle, suggDesc: ai.suggDesc }); }, 900);
  };
  return (
    <div className="dtab fade-in">
      <section className="dcard dcard--feature">
        <div className="dcard__feature-icon"><Icon name="wand" size={20}/></div>
        <div className="dcard__feature-body">
          <div className="eyebrow">Content AI</div>
          <h2 className="dh2">Write SEO copy from the post</h2>
          <p className="dim" style={{ marginTop: 6, fontSize: 13.5, lineHeight: 1.5 }}>
            We'll read the post body and suggest a focus keyword, an SEO title, and a meta description that match the page intent.
          </p>
        </div>
        <div className="dcard__feature-cta">
          <button className="btn btn--accent" disabled={busy} onClick={generate}>
            {busy ? <><Icon name="refresh" size={12}/> Generating…</> : <><Icon name="bolt" size={12}/> Generate SEO copy</>}
          </button>
          <div className="dim" style={{ fontSize: 11.5, marginTop: 8 }}>4 of 10 credits left this hour</div>
        </div>
      </section>

      {ai.status === "ready" && (
        <section className="dcard">
          <div className="dcard__head">
            <div>
              <div className="eyebrow">Suggestion · {new Date().toLocaleTimeString("en", { hour: "2-digit", minute: "2-digit" })}</div>
              <h2 className="dh2">Apply the suggestion?</h2>
            </div>
            <DotPill tone="green"><Icon name="check" size={10}/> Ready</DotPill>
          </div>
          <Field label="Suggested title">
            <input className="input" value={ai.suggTitle} onChange={e => setAi({ ...ai, suggTitle: e.target.value })}/>
          </Field>
          <Field label="Suggested description">
            <textarea className="input" rows={3} value={ai.suggDesc} onChange={e => setAi({ ...ai, suggDesc: e.target.value })}/>
          </Field>
          <Field label="Suggested keywords">
            <div className="row" style={{ gap: 6, flexWrap: "wrap" }}>
              <Tag>Lisakhanya careers</Tag><Tag>luxury candle jobs</Tag><Tag>Pietermaritzburg</Tag><Tag>candle makers</Tag>
            </div>
          </Field>
          <div className="row" style={{ justifyContent: "flex-end", marginTop: 12, paddingTop: 12, borderTop: "1px solid var(--line)" }}>
            <button className="btn btn--sm">Discard</button>
            <button className="btn btn--sm btn--accent" onClick={apply}><Icon name="check" size={11}/> Apply to fields</button>
          </div>
        </section>
      )}

      <section className="dcard">
        <div className="dcard__head"><div><div className="eyebrow">Recent</div><h2 className="dh2">Activity</h2></div></div>
        <div className="ai-log">
          {[
            { when: "2m ago", what: "Generated title + description", tone: "green" },
            { when: "1h ago", what: "Suggested 3 focus keywords", tone: "green" },
            { when: "yesterday", what: "Optimised internal links", tone: "neutral" },
          ].map((l, i) => (
            <div key={i} className="ai-log__row">
              <DotPill tone={l.tone}>{l.when}</DotPill>
              <span>{l.what}</span>
            </div>
          ))}
        </div>
      </section>
    </div>
  );
};

// Sub-component — score / count meter
const Meter = ({ value, tone }) => (
  <div className="meter">
    <div className="meter__fill" style={{ width: `${value}%`, background: tone }}/>
  </div>
);

Object.assign(window, { EditorDrawer });
