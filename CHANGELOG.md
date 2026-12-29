# Changelog

## 7.0.119

- **New: contact opt-in for every lead form.** **Rechat → General → Lead capture → Contact opt-in** sets the
  opt-in text, the Privacy Policy link and an optional phone number once, for the Leads Form block,
  `[rch_leads_form]`, the listing inquiry form, the agent page form and the mortgage tools popup. On a
  multisite, agent and office sites use the main site's settings unless they fill in their own. A block
  with its own consent text keeps it. Off by default: forms do not change until it is filled in.
- **Theme overrides:** a theme template that prints its own agent form needs `rch_lead_phone_required()`
  and `rch_lead_consent_html()` to follow the setting.

## 7.0.118

- **Fixed: the Listing block's place search ignored the country and state.** It now lists only places
  inside the block's boundary country / state, which default to the ones in General Settings. The
  boundary finder in General Settings follows the saved country / state too.
- **Fixed: listings set to another country got the General Settings state.** A Listing block or
  `[listings]` shortcode set to Canada with state "Any" was sent as Canada + California on a site whose
  default is US / California, so nothing matched. The default state is now added only inside its own
  country.
- **New: Client Deals.** The **Client Deals** block and `[rch_deals]` shortcode let a brokerage's clients
  sign in (Google, Facebook or an email link), see the deals they are on and download the documents
  their agent shared with them. Built on the Rechat SDK `<rechat-deals>` component, with a sign-in
  prompt, "Signed in as …" bar, sign out, and a clear message when loading fails. `?deal_id=<UUID>`
  opens one deal. Admins see a notice when the domain has no Rechat portal or the SDK has no Deals.
- **Requires a Rechat SDK build with Deals:** `2.9.2-alpha` or newer (the `alpha` tag since 2026-12-15).
  `2.9.1-alpha` and the stable `2.8.0` do not have it.

## 7.0.117

- **New: email logins to many agents at once.** **Rechat → Multisite → Users & roles → Email logins to
  agents** emails every agent, or only the addresses you paste, their username, a new password and the
  login link for their own site. **Check who gets it** lists who will and will not get one before
  anything is sent. Emails go out one by one with progress and a **Stop** button, and a second run skips
  agents already emailed. Network super admins and agents without an active site or valid email are
  always left out. The run stops after 3 failed emails in a row. Needs **Agent login emails** on.
- **Agent site status** shows when each agent was last emailed their login.
- **Fixed: "Update editor" said the login was emailed when it was not** (login emails off, or the mail
  could not be sent). An agent's password now changes only once the email has gone out.

## 7.0.116

- **Fixed: Rechat SDK loaded twice on agent, listing and Off Market pages.** The second copy stopped
  with a console error (`NotSupportedError: … "rechat-login-button" has already been used with this
  registry`) and was a wasted download. These pages now use the one shared script (`rechat-sdk-js`)
  that the plugin already loads in the page head. Listing view tracking also waits for the SDK when
  an optimization plugin defers it.
- **Theme overrides:** agent page overrides that print their own `@rechat/sdk` `<script>` tag still
  load it twice. Remove that tag from the theme template.

## 7.0.115

- **Listing page: payment calculator.** Every listing page now shows "Est. payment $…/mo" under the
  price and a **Payment Calculator** section after the features (before the listing agent). It is the
  plugin's Mortgage Calculator, prefilled for the home: list price (the price slider runs from half to
  one and a half times it), the listing's HOA fee converted to monthly, the MLS annual tax as the tax
  rate when the listing has it, 20% down and this week's Freddie Mac average rate. The estimate under
  the price follows what the visitor changes in the calculator. The breakdown chart uses shades of the
  Rechat primary color so it sits quietly on any theme. **Email me my estimate** uses the listing-page
  lead source and tags (on a sub-site the main site's when empty), and the lead is linked to the
  listing (listing id + MLS number). Not shown on rentals or on sold, leased, expired, withdrawn,
  cancelled or temporarily off-market listings.
- **Listing page: More Homes Like This.** A full-width row at the end of every listing page with up
  to 8 similar homes: same property type, price within 25%, one bedroom more or less, around the home.
  When fewer than 4 are found the search widens (about 1.6, 4, then 12 miles; price up to 50%). The
  home itself and MLS duplicates are left out, and the rest is ranked by price, distance, bedrooms,
  size and subtype. On a rental the row shows rentals. Cards use the Rechat listing card markup, so
  the site's own listing card styles apply. **See more homes** opens the Active Listings page centred
  on the home with the price range and bedrooms filled in. The row loads after the page, results are
  kept for 6 hours (no match: 1 hour; a failed Rechat request is not kept), and it stays hidden when
  nothing matches.
- **Settings:** both are on by default and can be turned off in **Rechat → General → Listing Page**.
  Developer filters: `rch_listing_mortgage_calculator_enabled`, `rch_listing_mortgage_calculator_atts`,
  `rch_listing_mortgage_context`, `rch_similar_listings_enabled`, `rch_similar_listings_search_body`,
  `rch_similar_listings_score`, `rch_similar_listings_max`.
- **Theme overrides:** no change needed. Both sections come from template parts that every override of
  `listing-single-custom.php` already includes from the plugin (the features part and the modal part).

## 7.0.110

- **Affordability tab: PMI in the payment breakdown.** The payment at the selected price is now
  itemised (principal & interest, property tax, home insurance, PMI when the down payment is under
  20%, HOA when set). The lines are whole dollars that always add up to the total shown; the same
  rule now applies to the calculator's donut legend.
- **Affordability tab: no-budget state.** When monthly debts leave no room for a housing payment
  under the debt-to-income limit, the tool says "Based on your income and monthly debts, we
  couldn’t estimate a home-buying budget." instead of showing $0, and hides the shopping buttons.
- **Affordability tab: two ways to shop.** *Find homes in my budget* opens the site's Active Listings
  page with the price the visitor picked as the max-price filter (no form). The page shows a short
  "your budget" banner, a clear message when nothing matches, and a link back to change the budget.
  The page is found automatically (first page with the Listing block or `[listings]`, "active" or
  "listings" pages first) or set per block (**Active Listings page**). *Help me find a home* opens the
  lead form; the lead carries the selected budget, the comfortable/stretch budgets and the inputs.
- **Lead forms: "When are you hoping to buy?"** Optional question in every mortgage popup (block
  setting **Ask "When are you hoping to buy?"**); the answer is saved in the Rechat lead note.
- **Mortgage Calculator tab: email the estimate.** New copy "Want to lower your monthly payment? Get
  your estimate by email, along with tips that could help you lower it." and the button **Email me my
  estimate**. On submit the lead is saved in Rechat with the full calculation and the visitor gets an
  email with the estimate, the payment breakdown and tips worked out from their numbers (PMI, rate,
  term …). The email is sent with the Rechat API (`POST /emails`, email campaign to the visitor's
  address) from the connected Rechat account; at most one email per address every 10 minutes. Block
  setting **Email the estimate to the visitor** turns it off.
  Good to know: Rechat sends the email as the Rechat user connected under Rechat → Connect (the API
  has no separate sender address). To keep it out of spam, authenticate that user's email domain in
  Rechat (Email Authentication: MX, SPF, DKIM, tracking CNAME and DMARC records on the domain); until
  then mail providers show it "via mg.rechat.com" and may file it as spam.
- Mortgage popups now post to their own action (`rch_mortgage_lead`): same nonce, anti-spam and agent
  assignment as the Leads Form block; the lead note is built on the server from the visitor's numbers.
- New filters: `rch_listing_list_html` (rendered `[listings]` / Listing block markup) and
  `rch_mortgage_estimate_email_body` (Rechat email campaign body).

## 7.0.109

- **New: three mortgage tools, as blocks and shortcodes.** Nothing changes on a site until someone
  adds one.
  - **Mortgage Calculator** (`[rch_mortgage_calculator]`): monthly payment split into principal &
    interest, property tax, homeowners insurance, PMI and HOA, plus loan amount, total interest,
    payoff date, the month PMI ends and a yearly amortization schedule. Down payment works in $ or %.
  - **Affordability Calculator** (`[rch_affordability_calculator]`): the highest home price at 36%
    debt-to-income, a stretch price at 43%, a "try a home price" slider and an
    Affordable / Stretch / Difficult meter.
  - **Mortgage Rates** (`[rch_mortgage_rates]`): this week's 30- and 15-year fixed national
    averages from Freddie Mac (no API key needed), the 1-week change, the 52-week range, the monthly
    payment on an example loan and a 52-week chart. "Use rate" fills in the calculator on the same page.
- **Every tool has its own lead popup.** Pick a Rechat lead channel and tags in each block's
  settings, or leave them empty to use the defaults in Rechat → General. The lead includes the
  visitor's numbers in the note, and the lead source is the tool's name. On agent sub-sites the lead
  is assigned to the agent, the same as the Leads Form block. The phone field is optional by default.
- **Mortgages page, as tabs:** the new **Mortgage Tools (tabs)** block holds the three tools and shows
  one at a time. Each tab carries a live number ($2,990/mo · Up to $348K · 30-yr 7.21%). Links like
  `#rates` open a tab directly, and "Use this rate" switches to the calculator with that rate filled in.
  Each tool inside keeps its own settings, lead channel and tags. The block pattern
  (Rechat → "Mortgages page") and `[rch_mortgages_page]` build the full page with a short FAQ. In the
  shortcode, prefix an attribute with `calculator_`, `affordability_` or `rates_` to set it for one
  tool only (e.g. `rates_lead_channel="…"`), and `default_tab="rates"` picks the tab that opens first.
- **Interactive inputs:** every amount has a slider and a box you can type in. The loan term is a row
  of buttons. The calculator shows a donut of the monthly payment and a year-by-year principal vs
  interest chart (hover or use the arrow keys). Affordability shows a debt-to-income gauge. Rates
  are shown as cards with a 52-week range and a loan-amount slider.
- **Branding:** buttons, sliders and tabs use the Rechat primary colour when one is set. The charts
  use a colour-blind-safe palette. Themes can override any `--rch-mt-*` CSS variable (colours,
  `--rch-mt-c1`…`--rch-mt-c5` for the charts, radius, display font). The tools adapt to the width of their
  container, so they work in narrow theme columns and on phones.
- User Guide: new "Add a Mortgages page" steps, the four mortgage blocks in the blocks table, examples and a
  "Mortgage tools attributes" reference.
- Rates are cached for 12 hours across the network. The last good copy is kept if Freddie Mac is
  unreachable. Public JSON: `/wp-json/rch/v1/mortgage-rates`.

## 7.0.107

- **Changed: the Testimonials block and shortcode now filter by the agent, not by the agent's
  brand.** When an agent is picked, the plugin sends the agent's ID to the Rechat SDK
  (`<rechat-testimonials agent_id="…">`) and keeps the site brand. Before, it swapped the site
  brand for the agent's mapped brand. Blocks that already have an agent picked keep working —
  nothing to re-save. An agent no longer needs a mapped Brand ID for this.
- **Shortcode:** `[rch_testimonials agent_id="…"]` now also takes the Agent ID itself
  (e.g. `agent_id="bbfa3a63-2fa0-4164-88e2-143e6ac6f9a0"`), besides the agent post ID and
  `current` (the agent of the agent page being viewed).
- **Renamed in the admin: "Rechat ID" is now "Agent ID"** for agents — on the agent edit screen,
  the Agents list column, and the Import / Export tab (field list, "match by" list, quick export
  button). The CSV column name stays `api_id`, so existing CSV files still import.
- **Renamed on the agent edit screen: "Agent IDs (from Rechat)" is now "MLS Agent IDs"**, so it
  is not mixed up with Agent ID. The values are the same as before.
- User Guide: `agent_id` added to the `[rch_testimonials]` attributes.
- Good to know: an agent added by hand has no Agent ID, so the block shows all testimonials for
  it. On an agent sub-site with no agent picked, nothing changes.

## 7.0.106

- **Fix: Leads Form block showed "Please log in to view and manage the lead channels and tags"
  to a logged-in admin.** On sites behind a firewall that blocks WordPress user lookups
  (GoDaddy / Sucuri Website Firewall blocks every `/wp-json/wp/v2/users…` address), the block
  could not confirm the login and showed that message instead of the form and its settings.
  The block now confirms the login through the plugin's own address
  (`/wp/v2/check_logged_in`), which those firewalls let through.
- Nothing changes on sites where the block already worked.

## 7.0.105

- **New: show one agent's testimonials in the Testimonials block.** The block sidebar has a new
  **Agent** field (searchable list of all agents). Pick an agent and the block shows only that
  agent's testimonials; "All testimonials (no agent filter)" keeps the old behaviour.
- **The agent is picked for you on agent pages.** When the block is opened inside an agent's
  editor and nothing was chosen yet, that agent is selected automatically. You can still change
  it to another agent or to all testimonials. Note: a Testimonials block that already sits in an
  agent's content switches to that agent the next time the agent is opened in the editor; the
  live page changes only after you press Update.
- **Shortcode:** `[rch_testimonials agent_id="123"]` (agent post ID) or
  `[rch_testimonials agent_id="current"]` for theme templates — on a single agent page it uses
  the agent being viewed.
- How it works: the agent's mapped Rechat brand (`brand_id`, set by "Map agent brands") is sent
  to the SDK instead of the site brand — the same way agent sub-sites already work. An agent
  without a mapped brand shows the site's testimonials. The editor preview follows the choice.

## 7.0.104

- **New: Neighborhood order & visibility (all themes, no theme edit needed).** A new screen,
  **Neighborhoods → Order & Visibility**, lists every neighborhood: drag the rows (or use the
  arrows) to set one order used on the home page and on the Neighborhoods page, and tick a box
  to hide a neighborhood from the **Home page**, the **Neighborhoods page** or the **Similar
  neighborhoods** sections. The same screen has **Neighborhoods per page** for the
  Neighborhoods page (empty = the current default). "Reset order" returns to the theme's
  default order. Hidden neighborhoods stay published: own link, sitemap, search and admin are
  unchanged.
- **New: "Display" box on each neighborhood** (editor sidebar): the same three hide boxes, plus
  **Similar neighborhoods on this page** — *Automatic* (default, same as before), *Choose
  neighborhoods* (tick the ones to show; listed in the site order) or *Hide the section*.
  The Neighborhoods list in wp-admin shows a "Display" column.
- How it works: themes run their own neighborhood queries, so the rules are applied to those
  queries on the front page, the neighborhoods archive and single neighborhood pages
  (`includes/neighborhoods/neighborhood-display.php`). Nothing changes on a site until an
  order is saved or a box is ticked. New neighborhoods are added at the end of a custom order.
  Themes can force or skip the rules with the query arg `rch_nh_context`
  (`home` / `archive` / `related` / `none`) and can test `rch_neighborhood_show_related()`
  before printing their similar section. "Hide the section" hides the standard
  `.related-neighbour` wrapper; a theme with a different wrapper needs that check.
  On Broadcast sub-sites, chosen similar neighborhoods fall back to Automatic (post IDs differ).
- **Fix: testimonials grid wider than a phone.** `.testimonials__list` columns used
  `minmax(400px, 1fr)`; now `minmax(min(100%, 400px), 1fr)`, so the cards never overflow
  narrow screens.

## 7.0.103

- **Fix: Agent Site Deploy wizard menu builder could create every menu item twice.** The
  background menu build is driven by the wizard's own polling AND by WP-cron. Both could pick
  up the same batch of sub-sites in the same second, and on a few sites both runs attached their
  items to one menu, so the header showed "Home, Home, Property Search, Property Search, …".
  The chunk runner now takes a network-wide MySQL lock (`GET_LOCK`, released automatically if
  PHP dies); a second runner that finds it taken just reports progress and the browser keeps
  polling. Sites already built with doubled items need the duplicates removed once in
  Appearance → Menus (or a WP-CLI clean-up).

## 7.0.102

- **New: `property_types` on `[rch_search_listing_form]`.** Limit a search bar to
  certain property types, e.g. `[rch_search_listing_form property_types="Commercial"]`
  for a commercial-only search. Takes a group name (`Commercial`, `Residential`,
  `Lease`, `Sale`, `Lots & Acreage`, `All Listings`) or exact types as a comma list
  (`Commercial,Multi-Family`). The bar starts on those types and the results page
  always stays inside them: a visitor's pick outside the list falls back to the allowed
  types. Add `disable_filter_property_types="true"` to hide the type picker. Documented
  in the user guide.

## 7.0.101

- **Listing photo gallery redone (listing detail + Off Market single).** "View all
  photos" now opens a full-screen dark lightbox instead of a small white card: the photo
  fills the screen, a "3 / 40" counter and the address sit in the top bar, thumbnails run
  along the bottom, and larger round arrows sit on the photo. Esc closes, ← / → move,
  swipe and pinch / double-tap zoom work on phones, the page stops scrolling behind it,
  and focus returns to what opened it. Neighbouring photos preload so the next swipe
  never shows an empty frame. The gallery button shows the photo count ("View all 40
  photos") and the last grid tile shows how many more there are ("+35"). Every tile is
  keyboard-reachable. Themes that copied the old `.rch-imgs-modal` rules are overridden.

- **New: `[rch_realscout_home_value]` shortcode.** The RealScout home value widget
  as a shortcode, for themes and page builders that cannot use the block. Same ID
  rules as the block: an agent sub-site uses that agent's RealScout number, everything
  else uses the Main Website ID, and nothing is rendered when no ID is set.
  `title` / `subtitle` replace the widget's own heading and text with yours
  (`hide_title` / `hide_subtitle` just hide them), `shadow_dom="false"` lets theme
  CSS style the widget's inputs, and the block's color / width settings are available
  as `background_color`, `title_color`, `subtitle_color`, `input_text_color`,
  `primary_button_color`, `primary_button_text_color`, `secondary_button_color`,
  `secondary_button_text_color` and `widget_width`. Documented in the user guide.

## 7.0.100

- **Fix: Rechat connection dropping.** The data sync cron job now refreshes the
  access token, and the "connection lost" alert is skipped on sites that were never
  connected.

## 7.0.99

- **New: brand-wide search bar on agent and office sites.**
  `[rch_search_listing_form scope="brand"]` searches every listing the brand has access
  to instead of only that agent's (or office's) listings. The results page shows the
  brand-wide results for that search only; opening the same page from the menu (for
  example an agent's **Active Listings** page) still shows the site's own listings.
  Without `scope="brand"` nothing changes.
- **For theme developers:** the search bar's redirect adds `?rch_listing_scope=brand`,
  which turns the agent/office listing scope off for that request (filter
  `rch_multisite_listing_scope_bypassed`). The bar's own `<rechat-listings>` carries
  `data-rch-listing-scope="brand"` so the sub-site scope is not injected into it. A theme
  can switch all its search bars to brand-wide with
  `add_filter('shortcode_atts_rch_search_listing_form', …)` setting `scope` to `brand`.
  Leads forms on such pages are still assigned to the sub-site's agent.

## 7.0.98

- **Fix: Broken listing pages showed a bare line of text.** When a listing page
  (`/listing-detail/…`) could not be shown, visitors saw only "No listing details found
  for this ID." on a blank white page with no site header or footer. It now opens inside
  the site's own theme (header, menu, footer) with a clear notice card and buttons back
  to the home page (and to the listings page when the site has one at `/listings/`,
  `/search/` or `/properties/`). Covers: listing not found, removed, invalid link, and
  Rechat being temporarily unreachable (with a **Try again** button).
- **SEO:** missing or removed listings now return a real **404** status, so search
  engines drop dead listing URLs. Temporary Rechat errors return **503** so search
  engines retry later instead of dropping the page.
- **For theme developers:** override the page with `rechat/listing-not-found.php` in
  the theme. Text and the listings link can be changed with the filters
  `rch_listing_unavailable_title`, `rch_listing_unavailable_message` and
  `rch_listing_unavailable_search_url`.

## 7.0.97

- **New: "Coming Soon" status in the Listing block.** Listing block → Listing
  Settings → Select Statuses now has a **Coming Soon** checkbox. Tick it alone to show
  only Coming Soon listings. "Active" still includes Coming Soon (plus Active, Active
  Under Contract, Incoming), so existing blocks are unchanged. Shortcode equivalent:
  `[listings listing_statuses="Coming Soon"]`.

## 7.0.95

- **New: RealScout settings page** (hidden, administrators only) at
  `wp-admin/admin.php?page=realscout` on the main site. Lists every agent with a
  field for their RealScout agent number, plus a **Main Website ID**. Accepts the
  number (e.g. `322973`) or the encoded ID pasted from RealScout
  (`QWdlbnQtMzIyOTcz`). Values are stored as hidden agent meta and never appear on
  the agent edit screen.
- **New: RealScout Home Value block.** Embeds RealScout's home value widget and
  loads its script automatically. The agent ID is never entered in the block: on an
  agent subsite it uses that agent's RealScout number from the main site; on the main
  site, office sites, and agents without a number it uses the Main Website ID.
  Pages broadcast to agent subsites pick up the right ID with no edits, and changes
  on the RealScout page apply to every site on the next page load. Widget colors and
  width are optional block settings; the editor shows a live preview.

## 7.0.93

- **Fix: Agent/Office wizard showed lead channel IDs instead of names.** The Lead
  Channel dropdown in the wizard (e.g. "Theme Agent Talk Lead Channel") listed raw
  IDs like `96b5a021-…` because it read a `title` field Rechat doesn't return. It now
  shows the channel name from Rechat (e.g. **Zillow**, **Default Route**), the same
  names as the theme option panel. Saved values are still channel IDs, so existing
  selections are unchanged.

## 7.0.92

- **Fix: Listing block preview stayed blank right after adding it in the editor.**
  When you added a Listing block in the Gutenberg editor, nothing showed until you
  saved the page and reloaded. The editor shows blocks inside an iframe, and the
  Rechat SDK was only loaded into it when the *saved* page already had a Listing
  block, so a newly added block had no SDK to render it.
- The SDK now always loads in the editor, so the listings preview appears as soon as
  the block is added. The live site is unchanged: the SDK still loads only on pages
  that use the block.

## 7.0.91

- **Fix: agent sync created duplicate agents.** The scheduled (cron) sync decides
  "update or add" by looking up agents that already have a Rechat ID. That lookup
  went through normal WordPress queries, so a theme filter that hides agents set to
  **Visibility: Hide** also hid them from the sync. Each sync then added a new,
  visible copy of every hidden agent. Draft, pending and private agents were
  skipped the same way and re-added too.
- The sync now reads existing agents straight from the database, across every
  status except trash, so theme or plugin query filters can't affect it. If an agent
  already has duplicates, the sync updates the oldest post (the original).
- Existing duplicates are **not** removed automatically. Delete the extra copies by
  hand (keep the oldest one).

## 7.0.90

- **New: User Guide inside the plugin.** A new **Rechat → User Guide** tab shows
  a full guide for site admins: connecting to Rechat, syncing, listings / blocks /
  shortcodes, Multisite agent websites step by step (network settings, creating
  sites, assigning themes, Agent wizard, agent logins), a reference of every
  Multisite and wizard button, settings, and troubleshooting.
- **Download or print it.** The tab has **Download guide (HTML)**, **Download
  Markdown** and **Print / Save as PDF** buttons. The Plugins screen has a new
  **User Guide** link next to Settings, and README.md links to the guide on GitHub.
- **Source:** `docs/user-guide.md`. After editing it, run `npm run build:guide` to
  regenerate `docs/user-guide-body.html` (tab) and `docs/user-guide.html` (download).

## 7.0.88

- **Fix: agent sub-sites kept showing old agent data after a Rechat sync.** Wizard
  tags like `{$email}` / `{$phone_number}` and agent-bound fields are meant to
  repaint on every sync, but two bugs stopped it on sub-sites whose theme differs
  from the network "Default theme for agent sub-sites":
  - Deploy looked up the agent's sub-site link after switching into the sub-site,
    where that hub meta doesn't exist, so the destination theme's own option keys
    were dropped and never written.
  - The sync refresh read the saved deploy recipe filtered to the network default
    theme's keys only, so the recipe looked empty and the refresh silently skipped.
  Both now use the wizard theme + the sub-site's own theme keys.
- **Page cache is purged after a sub-site deploy/refresh.** Kinsta full-page cache
  kept serving stale HTML after theme options changed. Deploys and sync refreshes
  now purge once per request (Kinsta MU plugin when present) and fire
  `rch_agent_wizard_purge_page_cache` with the affected blog IDs for other caches.
- **After updating:** run the Agent site wizard once with "All agent sub-sites" so
  sites deployed under the bug get their missing fields; later syncs keep them current.

## 7.0.87

- **Data sync status on the Connect tab.** Added a "Data sync status" card to
  `?page=rechat-setting&tab=connect-to-rechat` showing when agents/offices/regions/
  branding last synced, whether it succeeded, which trigger ran it (background cron
  vs manual "Sync now"), the per-type add/update summary, and the next scheduled
  cron run. Every sync now writes an `rch_last_data_sync` option (recorded at all
  return points of `rch_update_agents_offices_regions_data()`, so cron, manual, and
  settings-page syncs are all captured), mirroring the existing OAuth refresh log.
- **Explains WHY the automatic sync isn't running.** The card surfaces warnings when
  the cron event isn't scheduled, when `DISABLE_WP_CRON` is on (host system cron must
  hit wp-cron.php — normal on Kinsta, but worth verifying), when the last successful
  sync is overdue (>24h — WP-Cron is traffic-driven and low-traffic sites lag), and
  when the last run failed (shows the failure reason, e.g. an expired token). Before
  this, sync outcomes only went to `error_log` with no admin-visible surface.

## 7.0.64

- **Fix: Testimonials editor preview failed with a bad request.** The srcDoc
  iframe from 7.0.63 had no hostname (`about:srcdoc` origin), and the Rechat SDK
  resolves the portal by `window.location.hostname` — so it sent an empty
  hostname and the API rejected it ("Too small: expected string to have >=1
  characters"), leaving the preview blank. The preview now loads from an
  admin-ajax endpoint (`rch_testimonials_preview`) on the site host, so the SDK
  gets a real hostname and behaves exactly like the front-end. The endpoint is
  nonce- and capability-guarded and mirrors the `[rch_testimonials]` output.

## 7.0.63

- **Fix: Testimonials editor preview showed nothing.** The previous approach
  rendered the SDK `<rechat-root>` inline in the editor, but the Rechat SDK mounts
  the component by scanning the DOM when its script first runs — and in the editor
  the block is inserted after the SDK already initialised, so the inline element
  was never mounted (blank). The preview now renders inside a self-contained
  iframe (`srcDoc`) that loads the SDK with the markup already present,
  reproducing the front-end load order so the component always mounts. The iframe
  auto-sizes to its content and reloads when the title/count/color mode change.

## 7.0.62

- **New: live Testimonials preview in the editor.** The Testimonials block now
  renders the real Rechat SDK `<rechat-testimonials>` web component inside the
  block editor instead of a static placeholder. The SDK CSS/JS + brand id are
  passed to the editor (`rchTestimonialsPreview`) and the SDK is injected into
  the block's own document, so the custom element upgrades whether the canvas is
  iframed (WP 6.x) or not (Meta Boxes present). Changing the title, count, or
  color mode remounts the component to re-fetch. Falls back to the placeholder
  when no Rechat account is connected (no brand id). Front-end output unchanged.

## 7.0.61

- **Fix: Testimonials block was invisible in the editor.** The block previewed
  via `ServerSideRender`, which emits the Rechat SDK `<rechat-testimonials>` web
  component — but the SDK JS isn't loaded in the editor iframe, so the block
  rendered blank. Editors couldn't tell it was inserted and re-added it multiple
  times, which stacked duplicate testimonial sections on the published page. The
  editor now shows a clear static placeholder (title + settings summary) instead
  of the empty SSR preview; front-end output (the `[rch_testimonials]` shortcode)
  is unchanged. NOTE: pages that already have duplicate blocks must have the
  extra blocks removed by hand.

## 7.0.60

- **New: auto-register the site domain on the Rechat portal.** On OAuth connect
  and on every 12-hour data sync, the plugin checks the connected brand's portal
  hostnames via the Rechat API (`GET /brands/:brand/portal`) and, if this site's
  domain (`home_url()` host) is missing, POSTs it as the default hostname
  (`POST /brands/:brand/portal/hostnames`, `is_default=true`). Ensures every
  connected account has the correct site domain registered. New module
  `includes/portal/portal-hostname.php`; hostname filterable via
  `rch_portal_hostname`.
- **Change: default agent profile image is now `image-placeholder.jpg`.** Agent
  sync previously fell back to `assets/images/image-placeholder.svg` for agents
  with no `profile_image_url`; now uses `image-placeholder.jpg`.

## 7.0.59

- **Fix: Agent role can now edit Rank Math SEO.** The custom `agent` role never
  received Rank Math's `rank_math_*` capabilities (Rank Math only grants those to
  built-in roles), so agents couldn't edit the SEO meta box or open Rank Math
  admin pages (SEO Analyzer, Titles & Meta, Sitemap, etc.). The role now gets the
  full Rank Math capability set (filterable via `rch_agent_rank_math_caps`).
  Existing agent users pick this up automatically on the next admin load. Harmless
  when Rank Math is not installed.

## 7.0.58

- **Fix: Off Market single "View all photos" gallery rendered broken.** The
  off-market single page never enqueued `swiper-bundle.min.css`, so the modal
  Swiper (`rch-houses-mySwiper2` / `rch-houses-mySwiper`) fell back to
  `display:block` and slides stacked vertically. Enqueue the `rch-swiper` handle
  on `is_singular('off_market')` so the gallery slides horizontally like the
  listing-detail page. JS/Swiper init untouched.
- **New: Off Market leads route to the selected agent.** On the off-market single
  page, the lead-capture form now sets `assignee_email` to the Agent chosen in the
  listing's meta box (`agent_id` → that Agent's `email`), mirroring
  agents-single. Falls back to the previous default when no agent is selected.

## 7.0.57

- **New: Off Market Gutenberg block.** Wraps the `[rch_off_market]` shortcode as a
  block (`Off Market Block`) so editors configure it from the panel instead of
  typing shortcode attributes. Controls for display type (grid/swiper), title,
  status filter, limit, columns, order, and swiper options (space between, loop,
  autoplay, autoplay delay). Live preview via ServerSideRender; block CSS loads
  in the editor iframe.
- **New: grid pagination.** `[rch_off_market]` gains a `pagination` attribute
  (grid only, exposed as a block toggle). When on, `limit` becomes the per-page
  count and numbered page links render via `?om_page=N` (server-side, no JS).
- **Fix: theme `single.css` `.single img/video` leak on the Off Market single
  page.** The theme's generic image margins bled into the off-market single body
  (`body.single`) and the "View all photos" modal slider. Scoped overrides in
  `rch-off-market.css` and `rch-rechat-listing.css` neutralize the leak so the
  page and modal match the listing-detail UI; listing-detail pages are unaffected
  (not `body.single`).

## 7.0.51

- **New feature: Off Market listings (`off_market` CPT).** Manually-entered
  listings with **no Rechat API dependency** — an admin adds them under
  **Off Market → Add New** and they appear on the archive and via shortcode.
  - Fields (registry-driven meta boxes): status, rechat_id, list/sold date,
    price, currency, address (line/city/state/postal), latitude/longitude,
    bedrooms/bathrooms/square_feet, gallery, and an **Agent picked from the
    site's Agents**. Description uses the post editor.
  - **Gallery** uses the WordPress Media Library (multi-select, drag reorder),
    with a Featured Image fallback.
  - **Single page** reuses the existing listing-detail template parts (an adapter
    reshapes post meta into the API-shaped `$listing_detail`), so it matches the
    normal listing detail UI — including the agent card and the LocalLogic
    LocalContent widget when latitude/longitude are set. Empty fields never
    render (no empty labels/values/icons/containers).
  - **Status badge** uses "Privately" wording (Active/Coming Soon/Pending/Sold
    Privately) on the gallery and cards.
  - **Archive** at `/off-market/` — static, server-rendered responsive-grid
    cards. Theme-overridable via `rechat/off-market-archive-custom.php` and
    `rechat/off-market-single-custom.php`.
  - **New shortcode `[rch_off_market]`** — filterable grid or Swiper carousel.
    Attributes: `display_type` (normal|swiper), `status`, `limit`, `columns`,
    `orderby`, `order`, `title`, plus swiper options (`space_between`, `loop`,
    `autoplay`, `autoplay_delay`). Swiper mode self-loads Swiper 11 so it works
    on any page/theme. Full parameter docs in README.

## 7.0.48

- **Testimonial export — agent email column.** New `email` column carries the
  owning agent's profile email (from the linked hub `agents` post) on agent
  subsites; blank on the main site and office subsites.

## 7.0.47

- **Testimonial export — agent Rechat ID on agent subsites.** For agent subsites,
  the `brand_id` column now holds the owning agent's Rechat ID (`api_id` of the
  linked hub `agents` post) instead of the site brand. Main site and office
  subsites keep their brand id. Resolved cache-free so it stays correct across
  the per-site export loop.

## 7.0.46

- **Testimonial CSV export improvements.**
  - On multisite, exports testimonials from **every site in the network**, not just the current site.
  - Added three columns: `brand_id` (each site's `rch_rechat_brand_id`), `domain` (site host), and `url` (site home URL).
  - Name column strips a leading dash (e.g. `– Caroline Wood` → `Caroline Wood`).
  - Testimonial column is flattened to plain text (HTML stripped, entities decoded, whitespace collapsed).

## 7.0.45

- **Testimonials Gutenberg block.** New "Testimonials Block" renders the
  `[rch_testimonials]` shortcode (Rechat SDK web component) with inspector
  controls for title, count, and color mode.
- **Testimonials show all by default.** `[rch_testimonials]` and the block now
  omit the `limit` attribute when unset (0/empty) so the SDK returns every
  testimonial; set a number to cap.
- **Testimonial CPT import/export.** New CSV import/export on the Rechat
  Settings → Import / Export tab: export all `testimonial` posts
  (name, text, stars, link) and import the same columns (create or update by
  post_id).

## 7.0.44

- **Testimonials shortcode → web component.** `[rch_testimonials]` now renders the
  Rechat SDK web component (`<rechat-root><rechat-testimonials>`) instead of the old
  client-side JS fetch. `brand_id` comes from the site setting (`rch_rechat_brand_id`),
  consistent with every other Rechat shortcode. Attributes: `limit`, `title`, `color_mode`.
- **Broadcast ACF media.** ACF image/file/gallery fields now broadcast correctly to
  subsites. Their attachments are copied and the child post's meta is remapped to the
  new attachment IDs (ThreeWP Broadcast core only copies attached children + the featured
  image, so ACF media previously broadcast as a broken source-site ID).
- **Agent listings per page 10 → 12.** `rch_get_agent_listings_attrs()` sets
  `filter_pagination_limit="12"`.
- **Cleanup.** Removed the now-unused `assets/js/rch-testimonials.js` and
  `assets/css/rch-testimonials.css` and their registrations.
