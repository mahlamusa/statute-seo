---
title: Connect an AI agent
slug: connect-an-ai-agent
category: ai-tools
category_title: AI tools
tags: [ai, credits, permissions]
order: 17
excerpt: Let an AI agent in an app such as Claude Desktop, Claude Code, Cursor or VS Code read and improve your site's SEO through the WordPress MCP Adapter, with your permissions, a credit limit per call and a log of every change.
plan: free
screenshots: []
updated: 2026-12-04
---

Statute SEO offers its features to AI agents as WordPress *abilities*. An agent connected to your site through the **MCP Adapter** plugin can find and run them, for example to find posts with a low SEO score, fix their titles and descriptions, or check a site audit. The agent signs in as a WordPress user and can only do what that user can do in Statute SEO.

Abilities that only read or change your site are free. Abilities that run Statute Cloud AI tools spend credits, and only within the budget the agent states on each call (see [Credit budgets](#credit-budgets)).

## Before you start

- WordPress 6.9 or later (the Abilities API is part of WordPress).
- The **AI Agent Access** module switched on. It is on by default; check **Statute SEO > Modules**. See [Turn modules on and off](../modules/01-manage-modules.md).
- HTTPS on your site. WordPress offers application passwords only on sites served over HTTPS, or on local development sites.
- An AI app on your computer that supports MCP (Model Context Protocol), such as Claude Desktop, Claude Code, Cursor or VS Code. The web versions of Claude and ChatGPT cannot connect with an application password: they need an OAuth sign-in, which WordPress and the MCP Adapter do not provide.
- [Node.js](https://nodejs.org) on your computer. The setup in step 3 starts a small helper with `npx`, which comes with Node.js.

## 1. Install the MCP Adapter

Statute SEO does not include an MCP server. The MCP Adapter, a plugin from the WordPress project, provides one.

1. Go to **Plugins > Add New Plugin**.
2. Search for **MCP Adapter** and click **Install Now**, then **Activate**.

The adapter adds a server at `https://your-site.com/wp-json/mcp/mcp-adapter-default-server`. It exposes the abilities marked for AI agents, which includes every Statute SEO ability.

## 2. Create an application password

The agent signs in with an application password, not your normal password.

1. Choose the WordPress user the agent will act as. Use a user with only the permissions the agent needs: by default an Editor can work on posts and run site audits, but only an Administrator can change Statute SEO settings. See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).
2. Go to **Users > Profile** (or edit that user), scroll to **Application Passwords**, type a name such as `AI agent` and click **Add New Application Password**.
3. Copy the password. WordPress shows it only once.

To cut the agent off later, revoke the password in the same place.

## 3. Add your site to the AI app

Add this server to your AI app's MCP settings. Replace the address, user name and application password with yours.

```json
{
  "mcpServers": {
    "my-site": {
      "command": "npx",
      "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
      "env": {
        "WP_API_URL": "https://your-site.com/wp-json/mcp/mcp-adapter-default-server",
        "WP_API_USERNAME": "your-user-name",
        "WP_API_PASSWORD": "your-application-password"
      }
    }
  }
}
```

Restart the app. Ask the agent which Statute SEO abilities it can use: it lists them with the adapter's **discover abilities** tool.

## What an agent can do

Every Statute SEO ability is named `statute-seo/<name>`. Abilities from Statute SEO Pro are named `statute-seo-pro/<name>` and are listed in the same **Statute SEO** category.

| Ability | What it does | Credits |
|---|---|---|
| `get-job-status` | Reports the progress and result of a long task an agent started, such as a site audit, from the job ID the task returned. Jobs can be read for 7 days, by the user who started them or an administrator, and only while that user may still run the task that started the job. | Free |
| `get-site-overview` | Reads the **Dashboard** numbers: the Authority Score, the score distribution, issue counts and the action items, each with the filter that finds its posts. | Free |
| `find-posts` | Finds posts by SEO score, a missing SEO title, meta description or focus keyword, noindex, or an audit check they fail. Returns up to 100 posts a page and the total. | Free |
| `get-post-seo` | Reads a post's SEO fields (title, description, focus keywords, canonical URL, robots, schema type and social fields), its SEO score and the checks it fails. | Free |
| `update-post-seo` | Changes a post's SEO fields as an edit in the SEO drawer would, and answers the values before and after. | Free |
| `audit-post` | Runs the SEO audit of a post again and answers its new score and checks. | Free |
| `get-credit-balance` | Reports your Statute Cloud plan, credit balance, the price of each AI action and the most credits one agent call may spend on this site. Needs the site connected to Statute Cloud. | Free |
| `generate-titles-descriptions` | Writes SEO titles and meta descriptions for up to 50 posts with AI, in the background. Empty fields are filled; a field that already has a value gets suggestions that wait for your review, as with the bulk action. Progress can be followed for about 12 hours. | At most the per-post price for each post named |
| `optimize-posts` | Fixes the failing SEO checks of up to 50 posts with AI, in the background, like **Optimize with AI**. Progress can be followed for about 12 hours. | Up to the per-post maximum for each post named; usually less |
| `generate-alt-text` | Writes alt text for up to 50 Media Library images that have none, in the background. Images that already have alt text are skipped and not charged. | The per-image price for each image without alt text |
| `start-site-audit` | Starts the Site Auditor in the background and returns a job ID to follow with `get-job-status`. If an audit is already running, it follows that one instead of starting another. Needs **Site Auditor**. | Free |
| `get-site-audit` | Reads the latest Site Auditor report: health score, score distribution and the critical, warning and info issues with the posts, users or terms each affects, a page at a time. Needs **Site Auditor**. | Free |
| `start-bulk-audit` | Re-runs the SEO checks on up to 500 posts in the background and returns a job ID; the finished job lists each post's new score. A post without a score says why: `not_audited` (it was not audited, for example because its audit failed) or `no_access` (the user cannot edit it, or it no longer exists). Name the posts by ID, or give the filters of `find-posts` to audit the first 500 posts they find. Posts the user can't edit are listed as skipped. | Free |
| `list-broken-links` | Lists the broken links found in the content of posts the user can read, filtered by post or HTTP status, a page at a time. | Free |
| `recheck-broken-links` | Checks up to 2 broken links again now, for example after fixing them. Links that work again leave the list. | Free |
| `get-post-links` | Lists a post's internal and external links with their anchor text. Needs **Link Counter**. | Free |
| `get-schema-preview` | Returns the JSON-LD structured data a post prints on its page. | Free |
| `get-search-performance` | Reads Search Console clicks, impressions, CTR and average position for the last 7, 28, 90 or 180 days, by search query, page or date, or as site totals. Needs Search Console connected on **Statute SEO > Search Console**. | Free |
| `get-index-coverage` | Reads the Search Console index coverage sample: how many URLs are indexed, have errors, have warnings or are excluded, and the URLs with errors. Needs Search Console connected. | Free |
| `get-rankings` | Lists the keywords you track with their Google position, the change and the daily history, as in the rank tracking panel. Like opening that panel, each call first refreshes the plugin's local copy of your tracked-keyword list from Statute Cloud. Needs the site connected to Statute Cloud. | Free |
| `track-keywords` | Starts tracking keywords (up to 100 entries a call), optionally for a post the user can edit, within the keyword limit of your Statute Cloud plan. Needs the site connected to Statute Cloud. | Nothing at once; the daily rank checks are charged each day. The cost checked against the budget is a 30-day estimate: the rank check price for each batch of new keywords times 30 days |
| `list-redirects` | Lists your redirects with their source, target, HTTP code, status and hits, a page at a time. Search by source or target, or filter by status or code. Needs an Administrator. | Free |
| `create-redirect` | Adds a redirect with code 301, 302, 307, 410 or 451. If the source already has a redirect, it changes nothing and answers that redirect; the agent log shows that call as failed. Needs an Administrator. | Free |
| `update-redirect` | Changes the source, target, code or status of a redirect, and answers its values before and after. Needs an Administrator. | Free |
| `delete-redirects` | Deletes up to 100 redirects and their hit logs, and answers each deleted redirect as it was. Needs an Administrator. | Free |
| `list-404s` | Lists the missing addresses the 404 Monitor logged, most hits first, with their status. Needs **Status & Tools**. | Free |
| `resolve-404` | Fixes a logged 404: redirects it with a new 301 or 302 redirect, as **Promote to Redirect** does, or ignores it. Redirecting needs an Administrator and the **Redirections** module. Ignoring needs **Status & Tools**, or an Administrator when the entry is already redirected. | Free |
| `keyword-research` | Expands a seed keyword into keyword ideas with search volume, difficulty and intent, in the background, from AI research or live keyword data (live data may need a higher Statute Cloud plan). The result lists up to the number of keywords the agent asks for, at most 200, and also shows in the keyword research panel. While your previous run is still waiting for its result, nothing new is sent or charged and the agent follows that run instead, so two calls at the same moment start one run. | The research price, the same whatever the number of keywords |
| `create-content-brief` | Writes a content brief for a keyword from the live search results, in the background: an outline, the questions searchers ask, a target length, related terms and the competing pages. Nothing is written to a post. While your previous brief is still waiting for its result, nothing new is sent or charged and the agent follows that brief instead, so two calls at the same moment start one brief. May need a higher Statute Cloud plan. | The content brief price |
| `generate-faq` | Writes questions and answers from a post's content, in the background. The post is not changed: the pairs wait in the post's SEO drawer for you to insert them. While a FAQ for the same content is still being written, the agent follows it at no charge. | The FAQ price |
| `suggest-internal-links` | Suggests links from a post to your other published posts and pages, in the background. The post is not changed: you insert the suggestions you want from the post's SEO drawer. While suggestions for the same content are still being made, the agent follows them at no charge. May need a higher Statute Cloud plan. | The internal links price; suggestions already made for the same content are free |
| `run-cloud-audit` | Runs the cloud audit of your site (authority, backlinks, referring domains, top pages and keywords), as in the Site Auditor, in the background. If one is already running, it follows that one at no charge instead of starting another. Needs an Administrator and **Site Auditor**, and may need a higher Statute Cloud plan. | The cloud audit price |

Abilities that belong to a module are offered only while that module is on: `get-post-links` needs **Link Counter**, `start-site-audit`, `get-site-audit` and `run-cloud-audit` need **Site Auditor**, the four redirect abilities need **Redirections**, and `list-404s` and `resolve-404` need **404 Monitor**.

## Permissions

An agent gets exactly the permissions of the user it signs in as: each ability runs the same check as the Statute SEO screen it matches, and changes made in **Statute SEO > Settings > Permissions** apply straight away. That page is there only while the **Role Manager** module is on. Any signed-in user can see the list of abilities, as WordPress allows; running one is checked every time.

## Credit budgets

Abilities that use Statute Cloud AI tools spend credits. Each of them:

- needs the agent to say the most credits it allows for that call (`max_credits`);
- works out the most the call could cost before anything runs, and refuses without charging when that is more than `max_credits`, more than your site's limit, or more than your balance;
- answers only the estimate when the agent asks for a dry run (`dry_run`).
- refuses without charging when the action needs a higher Statute Cloud plan than yours, and names the plan (`plan_required`).

When the same run is already going, for example a cloud audit you started from the Site Auditor, an AI ability sends and charges nothing and follows that run instead: its answer says `already_running` and gives the job ID of that run. For keyword research and content briefs, that is your run already in progress, which may be for a different keyword than the one asked for. If another request is still sending the same run, the ability waits up to about 10 seconds for it. It follows that run only if the run is still going when the wait ends; if the run already finished, the ability starts and charges a new run, and `already_running` is false (link suggestions already made for the same content are answered free instead). If the other request is still sending after the wait, the ability answers `job_running` without charging, and the agent can call again shortly.

Set your site's limit on **Statute SEO > Modules**, in the **AI Agent Access** card: **Max credits per agent call** (50 by default). No call can spend more, whatever the agent asks for. Set it to 0 to stop agents from spending credits.

Agents cannot change this setting through Statute SEO abilities. The same application password can still reach the REST route the settings screens use, so to keep the limit out of the agent's reach, give it a user without the **Settings** permission.

The real charge is often lower than the estimate. Costs are listed in [What each action costs](../statute-cloud-and-credits/04-what-each-action-costs.md).

## See what agents changed

Every change an agent makes is logged:

1. Go to **Statute SEO > Status & Tools > Logs**.
2. Click **AI agent**.

Or click **View agent log** on the **AI Agent Access** card on **Statute SEO > Modules**.

The tab lists, newest first, the time, the user the agent signed in as, the ability, the posts or other items it changed, the credits charged and the result. Runs billed as they finish, such as AI fixes that run in the background, have charged nothing yet when the entry is saved: for them the tab shows **up to** the most the run could charge. Click a post ID to edit that post, when you may edit it. A run that started a background job and changed nothing yet shows its short job ID. Filter by user or ability. Reads and refused calls are not listed. Entries are deleted after 90 days.

The log is stored on your site. It is included when you export or erase a user's personal data (**Tools > Export Personal Data** and **Tools > Erase Personal Data**), and it is removed when you delete Statute SEO with **Delete all data on uninstall** switched on.

## Turn agent access off

Switch off **AI Agent Access** on **Statute SEO > Modules**. Agents then see no Statute SEO abilities. The log stays until its entries are 90 days old.

## Troubleshooting

- **There is no Application Passwords section on the profile.** Make sure the site loads over `https://`. Some security plugins and hosts also turn application passwords off; check your security plugin's settings or ask your host.
- **The address returns a web page instead of JSON.** If your site uses plain permalinks (**Settings > Permalinks**), `/wp-json/` addresses do not work. Use `https://your-site.com/?rest_route=/mcp/mcp-adapter-default-server` as `WP_API_URL` instead.
- **The agent finds no Statute SEO abilities.** Check that **AI Agent Access** is on in **Statute SEO > Modules**. If only some abilities are missing, switch on the module they need (see [What an agent can do](#what-an-agent-can-do)).

## Related

- [AI tools at a glance](16-ai-tools-overview.md)
- [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md)
- [Check logs and background jobs](../settings-and-tools/07-logs-and-scheduled-actions.md)
