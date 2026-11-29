---
title: Local business details and schema
slug: local-seo
category: integrations
category_title: Integrations
tags: [local-seo, schema, modules]
order: 2
excerpt: Add your business name, address, phone number, map position and social profiles so Statute SEO can describe your business to search engines with LocalBusiness structured data.
plan: free
screenshots: [integrations--local-seo--01-business-details.png, integrations--local-seo--02-additional-details.png, integrations--local-seo--03-front-end-schema.png]
updated: 2026-11-14
---

If you run a business that customers visit or call, such as a shop, restaurant, salon or practice, the Local SEO module tells search engines who you are and where to find you. You fill in your business details once, and Statute SEO adds them to every page as `LocalBusiness` structured data (or the more specific type you choose, such as `Bakery` or `Dentist`).

## 1. Switch on the Local SEO module

Local SEO is an optional module and is off on a new install. Switch it on when you need it.

1. Go to **Statute SEO > Modules**.
2. Find the **Local SEO** card under **Built-in modules** and switch it on. The card shows a green **Active** label and a **Settings** link.

## 2. Enter your business details

1. Go to **Statute SEO > Settings** and choose **Local SEO** under **Integrations** in the sidebar (or click **Settings** on the module card).
2. Fill in the main fields:

   | Field | What to enter |
   |---|---|
   | **Business type** | The schema.org type that best describes your business. `LocalBusiness` is the general type; choose a specific one, such as `Restaurant`, `Plumber`, `Dentist`, `Physician`, `LegalService`, `AccountingService` or `ExerciseGym`, if it fits. |
   | **Business name** | The name customers know you by. **Required**: nothing is output without it. |
   | **Street address**, **City**, **State/Province**, **Postal code** | Your address as it appears on your signage and on Google Maps. |
   | **Country code** | The two-letter ISO code, for example `GB`, `US` or `ZA`. The default is `US`. |
   | **Phone number** | Your number in international format, for example `+44 20 7946 0000`. |
   | **Email** | A public contact address. Leave it empty if you do not want it in the page source. |
   | **Price range** | How expensive you are, from `$` to `$$$$`. Available for every business type; leave it on **Not set** to leave it out. |

3. Click **Save changes**.

![The Local SEO settings with a demo bakery's name, address and phone number](../_media/integrations--local-seo--01-business-details.png)

Every type in the **Business type** list is a valid schema.org type.

## 3. Add the optional details

Click **Additional details** below the main fields to add:

| Field | What to enter |
|---|---|
| **Legal name** | Your registered company name, if it differs from the business name. |
| **Business description** | One or two sentences about what you do. |
| **Logo ID** | The Media Library ID of your logo image. Open the image in **Media > Library** and copy the number after `post=` in the page address. It is added to the structured data as the business logo. |
| **Website URL** | Leave empty to use your site address. |
| **Latitude** and **Longitude** | Your position in decimal degrees, with at least 5 decimal places as Google asks, for example `51.507351` and `-0.127758`. In Google Maps, right-click your location and click the numbers at the top of the menu to copy them. |
| **Opening hours** | One entry per line, in schema.org format, for example `Mo-Fr 09:00-17:00`. |
| **Social profile URLs** | One profile URL per line (Facebook, Instagram, LinkedIn and so on). They are added as `sameAs` links. |

![Additional details: description, map position, opening hours and social profiles](../_media/integrations--local-seo--02-additional-details.png)

Each opening hours line starts with two-letter day codes (`Mo`, `Tu`, `We`, `Th`, `Fr`, `Sa`, `Su`), as a single day, a range such as `Mo-Fr` or a list such as `Sa,Su`, followed by the opening and closing time in 24-hour format, for example `Sa 08:00-13:00`. Each valid line is added to the structured data as opening hours; lines in any other format are left out. Keep your hours up to date on your Google Business Profile as well.

Click **Save changes** when you are done.

## What you see on the front end

Open any page of your site and view its source. The Statute SEO JSON-LD block now contains an item of your business type with your name, description, URL, logo, address, map coordinates, phone number, email, opening hours, price range and social profiles (only the fields you filled in).

![The LocalBusiness item, here a Bakery, in the JSON-LD block of the homepage](../_media/integrations--local-seo--03-front-end-schema.png)

The business item is added to every page, alongside the site's WebSite and Organization items. Visitors do not see anything different on the page itself.

## Tips

- Use exactly the same name, address and phone number as on your Google Business Profile and other directories. Matching details help search engines trust them.
- Check the result with Google's Rich Results Test or the Schema Markup Validator after saving.
- If you have several locations, enter the main one here.

## Troubleshooting

- **No business item in the page source.** Check that the Local SEO module is on and that **Business name** is filled in.
- **The Local SEO section has no effect after switching the module off.** That is expected: the settings are kept, but nothing is output while the module is off.

## Related

- [Turn on the modules you need](../getting-started/04-turn-on-core-modules.md)
- [Structured data overview](../titles-meta-and-schema/08-structured-data-overview.md)
- [Choose a schema type for a post](../titles-meta-and-schema/09-schema-types-per-post.md)
- [Connect Google Search Console](../search-console/01-connect-search-console.md)
