---
title: Check authority and backlinks with a cloud audit
slug: cloud-audit
category: ai-tools
category_title: AI tools
tags: [ai, site-audit]
order: 15
excerpt: Run a cloud audit from the Site Auditor to see your domain authority, backlinks, referring domains, estimated organic traffic and top pages and keywords.
plan: statute-cloud
screenshots: [ai-tools--cloud-audit--02-running.png]
updated: 2026-11-14
---

The free site audit checks your pages from the inside. A cloud audit adds the outside view: how other sites link to yours and how much search traffic you get, from third-party SEO data. It costs **5 credits** and needs the **Solo** plan or higher. Only administrators can run it.

## Run a cloud audit

1. Go to **Statute SEO > Site Auditor**. (If the menu item is missing, switch on the **Site Auditor** module in **Statute SEO > Modules**.) You can also click **Open** on the **Cloud audit** card on **Statute SEO > AI**.
2. Find the **Statute Cloud — Authority and backlinks** card.
3. Click **Run cloud audit**. The card shows **Running**: "The cloud audit is running. The result appears here when it is ready."

![A cloud audit running in the Site Auditor](../_media/ai-tools--cloud-audit--02-running.png)

<!-- RECHECK: capture the result screen once a cloud audit completes for a public domain on staging. -->
## What the result shows

When it finishes, the card says "Audited" with the date and shows:

| Metric | Meaning |
|---|---|
| **Authority** | Domain authority score |
| **Backlinks** | Links from other sites to yours |
| **Referring domains** | Number of different sites linking to you |
| **Organic traffic** | Estimated monthly visits from search |
| **Organic keywords** | Keywords you rank for |

Below the metrics:

- **Top pages**: your pages with the most estimated traffic (**Page**, **Traffic**).
- **Top keywords**: keywords you rank for (**Keyword**, **Position**, **Traffic**).

A metric the data provider has no figure for shows "Not reported by the data provider". New or small sites often have little data.

The last result is kept until you run a new audit.

## If it doesn't work

| Message | Meaning |
|---|---|
| Statute Cloud could not complete this job. No credits were charged. Please try again later. | Statute Cloud could not get data for your domain. Nothing was charged. Sites on a local or private address cannot be audited. |
| The cloud audit is taking longer than usual. Reload the page later to see the result. | The job is still running. |
| The cloud audit could not be started. | Check your connection and credits, then try again. |

## Related

- [Audit your whole site](../dashboard/04-site-auditor.md)
- [Credits and plans](../statute-cloud-and-credits/03-credits-and-plans.md)
