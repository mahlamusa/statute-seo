// SEO Console — fake but plausible data
const SCORE = 72;
const POSTS_AUDITED = 34;
const AVG_SCORE = 61;

const SCORE_HISTORY = [38, 41, 44, 42, 47, 51, 54, 58, 56, 60, 64, 68, 70, 72];
const TRAFFIC_HISTORY = [120, 134, 128, 142, 158, 152, 171, 184, 192, 188, 210, 224, 238, 252];
const IMPRESSIONS = [1850, 2010, 1980, 2200, 2410, 2380, 2620, 2810, 2920, 2880, 3210, 3450, 3620, 3840];

const ACTIONS = [
  { sev: "critical", title: "12 posts missing meta descriptions", desc: "Google may auto-generate snippets that hurt CTR.", count: 12, icon: "warn" },
  { sev: "warn", title: "5 images without alt text on /shop", desc: "Accessibility + Image SEO impact.", count: 5, icon: "image" },
  { sev: "warn", title: "Sitemap last submitted 14 days ago", desc: "Resubmit via Instant Indexing for fresh pages.", count: 1, icon: "refresh" },
  { sev: "info", title: "3 thin content pages under 300 words", desc: "Consider merging, expanding, or noindexing.", count: 3, icon: "log" },
];

const RECENT_POSTS = [
  { title: "The complete guide to local SEO in 2026", url: "/local-seo-guide", score: 88, kw: "local seo", trend: 12, status: "good" },
  { title: "How IndexNow changed crawl economics", url: "/indexnow-economics", score: 74, kw: "indexnow", trend: 6, status: "good" },
  { title: "11 schema types that move rankings", url: "/schema-types", score: 67, kw: "schema markup", trend: -2, status: "ok" },
  { title: "Welcome to the storefront", url: "/", score: 52, kw: "—", trend: 0, status: "ok" },
  { title: "Untitled draft post", url: "/?p=347", score: 24, kw: "—", trend: -8, status: "poor" },
  { title: "Privacy policy", url: "/privacy", score: 31, kw: "privacy", trend: 0, status: "poor" },
];

const MODULES_BUILT_IN = [
  { id: "site-auditor", name: "Site Auditor", icon: "audit", desc: "Site-wide SEO analysis, logs, and scheduled-job status.", on: true, plan: "Free" },
  { id: "content-ai", name: "Content AI", icon: "wand", desc: "Use AI to write SEO-friendly titles, meta, and snippets.", on: true, plan: "Pro" },
  { id: "image-seo", name: "Image SEO", icon: "image", desc: "Auto-add alt text and title attributes to media.", on: true, plan: "Free" },
  { id: "rich-snippet", name: "Rich Snippets", icon: "code", desc: "Structured data and schema markup for all content types.", on: true, plan: "Free" },
  { id: "404", name: "404 Monitor", icon: "warn", desc: "Log broken URLs and redirect them to working pages.", on: true, plan: "Free" },
  { id: "indexing", name: "Instant Indexing", icon: "bolt", desc: "Push fresh URLs to Bing & Yandex via IndexNow.", on: true, plan: "Free" },
  { id: "links", name: "Link Counter", icon: "link", desc: "Count and track internal and external links per post.", on: true, plan: "Free" },
  { id: "local", name: "Local SEO", icon: "map", desc: "LocalBusiness schema and Google Maps integration.", on: false, plan: "Pro" },
  { id: "sitemap", name: "Sitemap", icon: "globe", desc: "Multi-stream XML sitemap with image & video support.", on: true, plan: "Free" },
  { id: "roles", name: "Role Manager", icon: "shield", desc: "Decide which user roles can access plugin features.", on: false, plan: "Free" },
];

const INTEGRATIONS = [
  { id: "woo", name: "WooCommerce", desc: "Products, categories & shop pages SEO.", on: true },
  { id: "acf", name: "Advanced Custom Fields", desc: "Index ACF fields in SEO analysis.", on: true },
  { id: "stories", name: "Web Stories", desc: "Schema for Google Web Stories.", on: true },
  { id: "bbpress", name: "bbPress", desc: "Forum, topic & QAPage schema.", on: false },
  { id: "buddypress", name: "BuddyPress", desc: "Member profiles & group metadata.", on: false },
];

const AUDIT_ISSUES = {
  critical: [
    { title: "Site is not using HTTPS", desc: "Search engines penalize insecure sites. Install an SSL certificate.", action: "Open SSL guide" },
    { title: "Homepage title exceeds 60 characters", desc: "Titles longer than 60 chars get truncated in Google results.", action: "Edit homepage title" },
  ],
  warn: [
    { title: "12 posts missing meta descriptions", desc: "Let Content AI generate them in bulk.", action: "Generate with AI" },
    { title: "Robots.txt blocks /shop subdirectory", desc: "Likely unintentional — review your robots rules.", action: "Open robots.txt" },
  ],
  info: [
    { title: "Average page weight is 1.8 MB", desc: "Consider lazy-loading below-the-fold images.", action: "See heavy pages" },
  ],
};

const FOUR_OH_FOURS = [
  { uri: ".well-known/appspecific/com.chrome.devtools.json", hits: 60, status: "active", redirect: "—", created: "2026-05-12 11:55" },
  { uri: "/old-product-page", hits: 23, status: "active", redirect: "—", created: "2026-05-10 09:12" },
  { uri: "/nonexistent-page-test", hits: 12, status: "redirected", redirect: "http://mpmf.local/", created: "2026-03-27 10:33" },
  { uri: "js/Dashboard.min.js", hits: 8, status: "active", redirect: "—", created: "2026-05-12 11:55" },
  { uri: "/blog/draft-7", hits: 5, status: "ignored", redirect: "—", created: "2026-04-28 14:02" },
  { uri: "css/main.min2.css", hits: 3, status: "active", redirect: "—", created: "2026-05-12 11:55" },
  { uri: "js/api.min.js", hits: 1, status: "active", redirect: "—", created: "2026-05-12 11:55" },
];

const LOGS = [
  { action: "Migrate", status: "success", time: "1h ago", data: "surerank · settings:true · posts:3/3 · {redirects:1/1}" },
  { action: "Migrate", status: "success", time: "1h ago", data: "surerank · posts:3/3 · {redirects:0/0}" },
  { action: "Migrate", status: "success", time: "1h ago", data: "surerank · posts:2/2" },
  { action: "Optimize", status: "error", time: "2h ago", data: "Post #347 — Rate limit exceeded. Retry in 59min." },
  { action: "Rate Limit", status: "exceeded", time: "2h ago", data: "10 items · {user_id:1, limit:10}" },
  { action: "Audit Webhook", status: "sent", time: "2h ago", data: "Post #347 · webhook: /webhook/seo-audit" },
  { action: "Audit", status: "success", time: "2h ago", data: "Post #347 · score:29" },
  { action: "Audit", status: "start", time: "2h ago", data: "Post #347" },
  { action: "Audit Request", status: "queued", time: "2h ago", data: "Post #347" },
  { action: "Optimize", status: "error", time: "2h ago", data: "Post #347 — Rate limit exceeded." },
];

const SCHEDULED = [
  { name: "seo_console_migrate_plugin", status: "pending", nextRun: "—", lastResult: "—" },
  { name: "seo_console_optimize_post", status: "pending", nextRun: "—", lastResult: "—" },
  { name: "seo_console_run_audit_post", status: "pending", nextRun: "—", lastResult: "—" },
  { name: "seo_console_site_audit_batch", status: "running", nextRun: "in 2m", lastResult: "ok" },
  { name: "seo_console_site_audit_batch", status: "completed", nextRun: "—", lastResult: "ok · 14 posts" },
  { name: "seo_console_optimize_post", status: "completed", nextRun: "—", lastResult: "ok" },
  { name: "seo_console_run_audit_post", status: "queued", nextRun: "in 5m", lastResult: "—" },
];

const MIGRATIONS_HISTORY = [
  { src: "surerank", at: "2026-05-12 12:09:44", count: "4 posts" },
  { src: "surerank", at: "2026-05-12 12:08:45", count: "3 posts" },
  { src: "surerank", at: "2026-05-12 11:57:28", count: "2 posts" },
  { src: "surerank", at: "2026-05-12 11:55:34", count: "3 posts" },
  { src: "surerank", at: "2026-05-12 11:51:38", count: "3 posts" },
  { src: "rankmath", at: "2026-03-24 10:13:57", count: "0 posts" },
];

Object.assign(window, {
  SCORE, POSTS_AUDITED, AVG_SCORE, SCORE_HISTORY, TRAFFIC_HISTORY, IMPRESSIONS,
  ACTIONS, RECENT_POSTS, MODULES_BUILT_IN, INTEGRATIONS, AUDIT_ISSUES, FOUR_OH_FOURS,
  LOGS, SCHEDULED, MIGRATIONS_HISTORY,
});
