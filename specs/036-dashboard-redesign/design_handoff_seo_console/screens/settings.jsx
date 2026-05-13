// SEO Console — Settings deep dive (Titles & Meta with live preview)
const SettingsRoot = () => {
  const [section, setSection] = React.useState("titles");

  const SECTIONS = [
    { group: "Core", items: [
      { id: "general", name: "General", icon: "settings" },
      { id: "api", name: "API Keys", icon: "code" },
      { id: "modules", name: "Modules", icon: "grid", count: 10 },
      { id: "opt", name: "Optimization", icon: "spark" },
      { id: "titles", name: "Titles & Meta", icon: "tag" },
    ]},
    { group: "Output", items: [
      { id: "sitemap", name: "Sitemap", icon: "globe" },
      { id: "llm", name: "LLM txt", icon: "wand" },
      { id: "image-seo", name: "Image SEO", icon: "image" },
      { id: "rich", name: "Rich Snippets", icon: "code" },
      { id: "local", name: "Local SEO", icon: "map" },
    ]},
    { group: "Tools", items: [
      { id: "404", name: "404 Monitor", icon: "warn" },
      { id: "indexing", name: "Instant Indexing", icon: "bolt" },
    ]},
    { group: "Integrations", items: [
      { id: "woo", name: "WooCommerce" },
      { id: "stories", name: "Web Stories" },
      { id: "acf", name: "ACF" },
      { id: "bbpress", name: "bbPress" },
      { id: "buddypress", name: "BuddyPress" },
    ]},
  ];

  return (
    <div className="page fade-in">
      <div style={{ marginBottom: 24 }}>
        <div className="kicker"><Icon name="settings" size={14}/> Settings</div>
        <h1 className="h-display" style={{ fontSize: 44 }}>Configure <em>everything.</em></h1>
      </div>
      <div className="col-2--wide col-2">
        <div className="card" style={{ padding: 14, position: "sticky", top: 90, alignSelf: "start" }}>
          {SECTIONS.map(g => (
            <div key={g.group}>
              <div className="subnav__group">{g.group}</div>
              {g.items.map(it => (
                <button key={it.id} className={cx("subnav__item", section === it.id && "is-active")} onClick={() => setSection(it.id)}>
                  <span className="row" style={{ gap: 10 }}>
                    {it.icon && <Icon name={it.icon} size={14}/>}
                    {it.name}
                  </span>
                  {it.count != null && <span className="dim mono" style={{ fontSize: 11 }}>{it.count}</span>}
                </button>
              ))}
            </div>
          ))}
        </div>
        <div>
          {section === "titles" && <TitlesMeta />}
          {section === "general" && <GeneralSettings />}
          {section === "api" && <ApiKeys />}
          {section === "sitemap" && <SitemapSettings />}
          {section === "llm" && <LlmSettings />}
          {section === "image-seo" && <ImageSeoSettings />}
          {section === "rich" && <RichSnippetSettings />}
          {section === "local" && <LocalSeoSettings />}
          {section === "404" && <FourOhFourSettings />}
          {section === "indexing" && <IndexingSettings />}
          {section === "opt" && <OptSettings />}
          {section === "modules" && <Modules />}
          {section === "woo" && <WooSettings />}
          {section === "stories" && <StoriesSettings />}
          {section === "acf" && <ACFSettings />}
          {section === "bbpress" && <BbpressSettings />}
          {section === "buddypress" && <BuddypressSettings />}
        </div>
      </div>
    </div>
  );
};

// Live SERP preview
const SerpPreview = ({ title, desc, url }) => (
  <div style={{ background: "var(--surface)", border: "1px solid var(--line)", borderRadius: "var(--radius-sm)", padding: 16, fontFamily: "Arial, sans-serif" }}>
    <div style={{ fontSize: 11, color: "var(--ink-3)", marginBottom: 4 }}>{url}</div>
    <div style={{ fontSize: 18, color: "#1a0dab", fontWeight: 400, lineHeight: 1.3, marginBottom: 4, fontFamily: "Arial, sans-serif" }}>{title.length > 60 ? title.slice(0, 60) + "…" : title}</div>
    <div style={{ fontSize: 13, color: "var(--ink-2)", lineHeight: 1.4 }}>{desc.length > 160 ? desc.slice(0, 160) + "…" : desc}</div>
  </div>
);

const TitlesMeta = () => {
  const [title, setTitle] = React.useState("%site_name% %page% - %tagline%");
  const [desc, setDesc] = React.useState("%tagline%");
  const [sep, setSep] = React.useState("·");
  const [tog, setTog] = React.useState({ noindexEmpty: true, rewrite: true, capitalize: true, disableAuthor: true });
  const rendered = title.replace("%site_name%", "Acme Coffee").replace("%page%", "").replace("%tagline%", "Single origin, roasted weekly").replace(/\s+/g, " ").trim();
  return (
    <div className="card">
      <div className="card__head">
        <div>
          <div className="eyebrow">Core / Titles & Meta</div>
          <h2 className="h2" style={{ marginTop: 4 }}>How titles compose</h2>
        </div>
        <button className="btn btn--accent btn--sm">Save changes</button>
      </div>
      <div style={{ background: "var(--surface-2)", padding: 14, borderRadius: 10, marginBottom: 18 }}>
        <div className="eyebrow" style={{ marginBottom: 8 }}>Live SERP preview</div>
        <SerpPreview title={rendered} desc="Single origin, roasted weekly" url="acmecoffee.com › home" />
      </div>
      <Field label="Title separator" hint="Used to join title segments">
        <div className="row" style={{ gap: 6 }}>
          {["·", "—", "|", "/", "-"].map(s => (
            <button key={s} className="btn btn--sm" style={{ background: sep===s?"var(--ink)":"var(--surface)", color: sep===s?"var(--surface)":"var(--ink)", minWidth: 34 }} onClick={() => setSep(s)}>{s}</button>
          ))}
        </div>
      </Field>
      <Field label="Homepage title" hint="Variables: %site_name% %tagline% %page%">
        <input className="input mono" value={title} onChange={e => setTitle(e.target.value)} />
      </Field>
      <Field label="Homepage description">
        <input className="input mono" value={desc} onChange={e => setDesc(e.target.value)} />
      </Field>
      {[
        ["noindexEmpty", "Noindex empty taxonomies", "Skip categories/tags with zero posts"],
        ["rewrite", "Rewrite title", "Override theme-provided <title> tag"],
        ["capitalize", "Capitalize titles", "Title Case Each Word"],
        ["disableAuthor", "Disable author archives", "Removes /author/* URLs"],
      ].map(([k, l, h]) => (
        <Field key={k} label={l} hint={h}>
          <Toggle on={tog[k]} onChange={v => setTog(s => ({ ...s, [k]: v }))} />
        </Field>
      ))}
    </div>
  );
};

const GeneralSettings = () => {
  const [s, setS] = React.useState({ strip: true, nofollowExt: true, nofollowImg: false, newWindow: true, crumbs: true, frontend: true });
  return (
    <div className="card">
      <div className="card__head">
        <div>
          <div className="eyebrow">Core / General</div>
          <h2 className="h2" style={{ marginTop: 4 }}>Sitewide behavior</h2>
        </div>
        <button className="btn btn--accent btn--sm">Save</button>
      </div>
      {[
        ["strip", "Strip category base", "Removes /category/ from URLs"],
        ["nofollowExt", "Nofollow external links"],
        ["nofollowImg", "Nofollow image links"],
        ["newWindow", "Open external in new window"],
        ["crumbs", "Breadcrumbs", "Inject schema-ready breadcrumbs"],
        ["frontend", "Frontend SEO score", "Show a score widget on each post"],
      ].map(([k, l, h]) => (
        <Field key={k} label={l} hint={h}><Toggle on={s[k]} onChange={v => setS(x => ({ ...x, [k]: v }))} /></Field>
      ))}
      <Field label="Breadcrumbs separator"><input className="input mono" defaultValue="·" style={{ maxWidth: 100 }}/></Field>
      <Field label="Google verification" hint="Paste content of <meta> verify tag"><input className="input mono" placeholder="abcdef123…" /></Field>
      <Field label="Bing verification"><input className="input mono" placeholder="" /></Field>
    </div>
  );
};

const ApiKeys = () => (
  <div className="card">
    <div className="card__head">
      <div><div className="eyebrow">Core / API Keys</div><h2 className="h2" style={{ marginTop: 4 }}>AI & external services</h2></div>
      <button className="btn btn--accent btn--sm">Save</button>
    </div>
    <Field label="OpenAI API key" hint="Used by Content AI for title & meta generation">
      <div>
        <div className="row" style={{ position: "relative" }}>
          <input className="input mono" type="password" defaultValue="sk-•••••••••••••••••" />
          <button className="btn btn--sm btn--ghost" style={{ position: "absolute", right: 6 }}><Icon name="eye" size={12}/></button>
        </div>
        <div style={{ marginTop: 8 }}>
          <Bar value={55} tone="var(--gold)" />
          <div className="row" style={{ justifyContent: "space-between", marginTop: 4, fontSize: 11.5 }}>
            <span className="dim">Strength</span><span style={{ color: "var(--gold)", fontWeight: 600 }}>Fair</span>
          </div>
        </div>
      </div>
    </Field>
    <Field label="OpenAI Model">
      <select className="select"><option>GPT-4 Turbo</option><option>GPT-4o</option><option>GPT-4o mini</option><option>Claude Haiku 4.5</option></select>
    </Field>
    <Field label="API calls per user per hour" hint="Rate-limit AI features"><input className="input mono" defaultValue="10" type="number" style={{ maxWidth: 120 }}/></Field>
  </div>
);

const SitemapSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Output / Sitemap</div><h2 className="h2" style={{ marginTop: 4 }}>XML sitemap</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Items per page"><input className="input mono" defaultValue="200" style={{ maxWidth: 140 }}/></Field>
    <Field label="Include images"><Toggle on={true} onChange={() => {}} /></Field>
    <Field label="Include featured image"><Toggle on={true} onChange={() => {}} /></Field>
    <Field label="Exclude posts" hint="Comma-separated IDs"><input className="input mono" placeholder="142, 188, 244" /></Field>
    <Field label="HTML sitemap"><Toggle on={true} onChange={() => {}} /></Field>
    <Field label="HTML sitemap display"><input className="input mono" defaultValue="shortcode" style={{ maxWidth: 200 }}/></Field>
    <Field label="Authors sitemap"><Toggle on={true} onChange={() => {}} /></Field>
    <div className="row" style={{ marginTop: 18, padding: 14, background: "var(--surface-2)", borderRadius: 10, justifyContent: "space-between" }}>
      <div>
        <div style={{ fontWeight: 600 }}>sitemap_index.xml</div>
        <div className="dim mono" style={{ fontSize: 12.5 }}>http://mpmf.local/sitemap_index.xml</div>
      </div>
      <button className="btn btn--sm"><Icon name="external" size={11}/> View</button>
    </div>
  </div>
);

const LlmSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Output / llms.txt</div><h2 className="h2" style={{ marginTop: 4 }}>AI discoverability</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <p style={{ color: "var(--ink-3)", fontSize: 13, marginTop: -10, marginBottom: 18 }}>Configure how the plugin publishes llms.txt and llms-full.txt — manifests that help language models discover your most authoritative content.</p>
    <Field label="Enable llms.txt"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Post types"><div className="row" style={{ flexWrap: "wrap", gap: 6 }}><Tag onRemove={() => {}}>Posts</Tag><Tag onRemove={() => {}}>Pages</Tag><Tag onRemove={() => {}}>product</Tag><Tag onRemove={() => {}}>+ 2</Tag></div></Field>
    <Field label="Max posts per type"><input className="input mono" defaultValue="20" style={{ maxWidth: 120 }}/></Field>
    <Field label="Enable llms-full.txt"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Max words per entry"><input className="input mono" defaultValue="2000" style={{ maxWidth: 120 }}/></Field>
    <Field label="Custom about text"><textarea className="input" rows="3" placeholder="One sentence about your site that LLMs will index"/></Field>
  </div>
);

const ImageSeoSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Output / Image SEO</div><h2 className="h2" style={{ marginTop: 4 }}>Auto alt & title</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <p style={{ color: "var(--ink-3)", fontSize: 13, marginTop: -10, marginBottom: 18 }}>Variables: <code className="mono" style={{ background: "var(--surface-2)", padding: "1px 5px", borderRadius: 4 }}>%title%</code> <code className="mono" style={{ background: "var(--surface-2)", padding: "1px 5px", borderRadius: 4 }}>%filename%</code> <code className="mono" style={{ background: "var(--surface-2)", padding: "1px 5px", borderRadius: 4 }}>%category%</code> <code className="mono" style={{ background: "var(--surface-2)", padding: "1px 5px", borderRadius: 4 }}>%sitename%</code></p>
    <Field label="Add missing alt text"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Alt text format"><input className="input mono" defaultValue="%title%"/></Field>
    <Field label="Add missing title attributes"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Title format"><input className="input mono" defaultValue="%title%"/></Field>
  </div>
);

const RichSnippetSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Output / Rich Snippets</div><h2 className="h2" style={{ marginTop: 4 }}>Schema markup</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Default article type"><select className="select"><option>Article</option><option>NewsArticle</option><option>BlogPosting</option></select></Field>
    <Field label="Enable Product schema for WooCommerce"><Toggle on={true} onChange={() => {}}/></Field>
  </div>
);

const LocalSeoSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Output / Local SEO</div><h2 className="h2" style={{ marginTop: 4 }}>Local business</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Business type"><select className="select"><option>LocalBusiness</option><option>Restaurant</option><option>Store</option></select></Field>
    <Field label="Business name"><input className="input" placeholder="Acme Coffee Roasters"/></Field>
    <Field label="Street address"><input className="input"/></Field>
    <div className="grid-3" style={{ padding: "14px 0", borderBottom: "1px dashed var(--line)" }}>
      <div><div style={{ fontSize: 12.5, marginBottom: 4 }}>City</div><input className="input"/></div>
      <div><div style={{ fontSize: 12.5, marginBottom: 4 }}>State</div><input className="input"/></div>
      <div><div style={{ fontSize: 12.5, marginBottom: 4 }}>Postal code</div><input className="input"/></div>
    </div>
    <Field label="Country"><input className="input" defaultValue="US" style={{ maxWidth: 100 }}/></Field>
    <Field label="Phone"><input className="input"/></Field>
    <Field label="Email"><input className="input"/></Field>
  </div>
);

const FourOhFourSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Tools / 404 Monitor</div><h2 className="h2" style={{ marginTop: 4 }}>404 logging</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Log mode"><select className="select"><option>Simple (URI only)</option><option>Detailed (URI + referrer)</option></select></Field>
    <Field label="Ignore query parameters"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Exclude patterns"><input className="input mono" defaultValue="/wp-admin/ /wp-includes/ /favicon.ico"/></Field>
    <Field label="Maximum log entries"><input className="input mono" defaultValue="1000" style={{ maxWidth: 140 }}/></Field>
  </div>
);

const IndexingSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Tools / Instant Indexing</div><h2 className="h2" style={{ marginTop: 4 }}>IndexNow</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Enable Instant Indexing"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="IndexNow API key">
      <div>
        <input className="input mono" type="password" defaultValue="••••••••"/>
        <div style={{ marginTop: 8 }}><Bar value={55} tone="var(--gold)"/><div className="row" style={{ justifyContent: "space-between", marginTop: 4, fontSize: 11.5 }}><span className="dim">Strength</span><span style={{ color: "var(--gold)", fontWeight: 600 }}>Fair</span></div></div>
      </div>
    </Field>
    <Field label="Auto-submit post types"><div className="row" style={{ flexWrap: "wrap", gap: 6 }}><Tag onRemove={() => {}}>Posts</Tag><Tag onRemove={() => {}}>Pages</Tag></div></Field>
  </div>
);

const OptSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Core / Optimization</div><h2 className="h2" style={{ marginTop: 4 }}>Where to apply</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Auto-apply optimizations"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Post types"><div className="row" style={{ flexWrap: "wrap", gap: 6 }}><Tag onRemove={()=>{}}>Posts</Tag><Tag onRemove={()=>{}}>Pages</Tag><Tag onRemove={()=>{}}>Media</Tag><Tag onRemove={()=>{}}>+ 1</Tag></div></Field>
    <Field label="Geo-targeting"><Toggle on={true} onChange={() => {}}/></Field>
  </div>
);

const WooSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Integration / WooCommerce</div><h2 className="h2" style={{ marginTop: 4 }}>Products & shop</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Product title format"><input className="input mono" defaultValue="%product_name% - %sitename%"/></Field>
    <Field label="Product description format"><input className="input mono" defaultValue="%product_shortdesc%"/></Field>
    <Field label="Category title format"><input className="input mono" defaultValue="%term_title% Products - %sitename%"/></Field>
    <Field label="Shop page title"><input className="input mono" defaultValue="Shop - %sitename%"/></Field>
    <Field label="Enable Product schema"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Enable Product OG tags"><Toggle on={true} onChange={() => {}}/></Field>
  </div>
);
const StoriesSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Integration / Web Stories</div><h2 className="h2" style={{ marginTop: 4 }}>Google Web Stories</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Story title format"><input className="input mono" defaultValue="%title% - %sitename%"/></Field>
    <Field label="Story description"><input className="input mono" defaultValue="%excerpt%"/></Field>
    <Field label="Enable WebStory schema"><Toggle on={true} onChange={() => {}}/></Field>
  </div>
);
const ACFSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Integration / ACF</div><h2 className="h2" style={{ marginTop: 4 }}>Custom fields</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Fields to analyze"><div className="row" style={{ flexWrap: "wrap", gap: 6 }}><Tag onRemove={()=>{}}>all</Tag></div></Field>
  </div>
);
const BbpressSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Integration / bbPress</div><h2 className="h2" style={{ marginTop: 4 }}>Forums</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Forum title format"><input className="input mono" defaultValue="%forum_title% - %sitename%"/></Field>
    <Field label="Topic title format"><input className="input mono" defaultValue="%topic_title% | %forum_title%"/></Field>
    <Field label="Noindex forums"><input className="input mono"/></Field>
    <Field label="Enable QAPage schema"><Toggle on={true} onChange={() => {}}/></Field>
  </div>
);
const BuddypressSettings = () => (
  <div className="card">
    <div className="card__head"><div><div className="eyebrow">Integration / BuddyPress</div><h2 className="h2" style={{ marginTop: 4 }}>Members & groups</h2></div><button className="btn btn--accent btn--sm">Save</button></div>
    <Field label="Member profile title"><input className="input mono" defaultValue="Member: %user_name% | %sitename%"/></Field>
    <Field label="Member profile description"><input className="input mono" defaultValue="View %user_name% profile on %sitename%."/></Field>
    <Field label="Group title"><input className="input mono" defaultValue="%group_name% - %sitename%"/></Field>
    <Field label="Noindex member profiles"><Toggle on={true} onChange={() => {}}/></Field>
    <Field label="Noindex groups"><Toggle on={false} onChange={() => {}}/></Field>
  </div>
);

window.SettingsRoot = SettingsRoot;
