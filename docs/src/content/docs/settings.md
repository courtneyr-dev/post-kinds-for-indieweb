---
title: Settings
description: "Reference for every Reactions screen in wp-admin: Settings tabs, API Connections, Import, Webhooks, Quick Post, Syndication, and Check-ins."
---

Find the settings screens under **Reactions** in wp-admin. Administrators can also change [Daymark settings](#daymark-marks) through the WordPress REST API.

Defaults below are the values the plugin registers in code. Settings, API Connections, Import, and Webhooks require the `manage_options` capability (administrators); Quick Post, Syndication, and Check-ins require `edit_posts` (authors and up).

## Settings page (Reactions → Settings)

The Settings page has nine tabs: **General, Content, Listen, Watch, Read, Checkin, Integrations, Performance, Tools**.

![General settings tab showing plugin options](../../assets/screenshots/admin-general-settings.png)

### General tab

- **Default category** (default None). Automatically adds this category to any post that has a post kind (including posts made through Micropub). Applied once when the post is first saved; you can remove it from an individual post. Choose "— None —" to turn it off. Since 1.4.2 it applies only to stream-shaped posts (composer posts, Status/Aside formats, or activity kinds like listen/watch/checkin) — long-form articles and reviews don't get it.
- **Default Post Status** (default Published). Status for new reaction posts: Published, Draft, Pending Review, or Private.
- **Enable Microformats** (default On). Adds microformats2 markup to reaction posts for IndieWeb compatibility. Turn off only if another plugin or your theme handles microformats.
- **Enable Syndication** (default On). Allows sending reactions to syndication targets. The setting notes it requires the Syndication Links plugin.
- **Sync Post Formats to Kinds** (default On). Automatically sets the Post Kind when the Post Format changes, and vice versa, using a mapping table shown on this tab (for example Audio → listen, Video → watch, Link → bookmark, Image → photo). You can adjust the mapping per format.

Note: earlier versions showed an **Enabled Reaction Types** checkbox grid here. It was removed on 2026-07-10 because nothing at runtime read it — disabling a kind never changed the editor, taxonomy, or blocks. The control returns if and when that enforcement is implemented.

### Content tab

- **Auto-fetch Metadata** (default On). Automatically fetches metadata from external APIs when creating posts.
- **Cache Duration** (default 24 hours). How long to cache API responses: 1 hour, 6 hours, 12 hours, 24 hours, 3 days, or 1 week.
- **Image Handling** (default Download to Media Library). What to do with cover art and artwork from external sources: Download to Media Library (sideload), Link to External URL (hotlink), or Do Not Include Images.

### Listen tab

- **Auto-Sync Music** (default Off). Automatically imports new music scrobbles from your connected music service.
- **Music Import Source** (default ListenBrainz). Primary source for importing scrobble history: ListenBrainz or Last.fm.
- **Embed Player** (default None). Preferred music service for embedding players in listen posts: None, Spotify, Apple Music, YouTube Music, Bandcamp, or SoundCloud. The plugin searches for and embeds tracks from this service when importing.
- **Auto-Sync Podcasts** (default Off). Automatically imports podcast episodes with highlights from Readwise/Snipd.
- **Default Rating** (default 0). Default rating for listen posts (0 = no rating).
- **Scrobble to Last.fm** (default Off). Automatically scrobbles listen posts to Last.fm when published. Requires a Last.fm session key (connect on the API Connections page). This is a POSSE feature — it sends data out only when you turn it on.

### Watch tab

- **Auto-Sync Movies & TV** (default Off). Automatically imports movies and TV shows you watch.
- **Import Source** (default Trakt). Primary source for watch history: Trakt or Simkl.
- **Default Rating** (default 0). Default rating for watch posts (0 = no rating).
- **Include Rewatches** (default Off). Creates posts for rewatched content (the screen warns this may create duplicates).
- **Sync to Trakt** (default Off). Automatically syncs watch posts to Trakt history when published. Requires a Trakt OAuth connection. POSSE feature, off unless you enable it.

### Read tab

- **Auto-Sync Books** (default Off). Automatically imports books you're reading or have read.
- **Book Import Source** (default Hardcover). Primary source for book history: Hardcover or Readwise Books. Readwise imports include Kindle highlights.
- **Auto-Sync Articles** (default Off). Automatically imports articles with highlights from Readwise.
- **Default Read Status** (default To Read). Default status for new read posts: To Read, Currently Reading, Finished, or Abandoned.

### Checkin tab

- **Auto-Sync Checkins** (default Off). Automatically imports check-ins from Foursquare/Swarm.
- **Default Location Privacy** (default Approximate). Default privacy level for new check-ins: **Public (exact location)** shows full address, venue name, and precise coordinates; **Approximate** shows the venue name, city, region and country, and withholds the street address, postal code, coordinates, map, venue URL and OpenStreetMap ID, so an approximate check-in gets no map pin; **Private (hidden)** stores the location but never displays it publicly — for home, work, or other private places.
- **Venue Search Source** (no default listed). Which service powers venue search in the editor: OpenStreetMap (Nominatim), Foursquare (requires API key), or Both (Foursquare first, OSM fallback).
- **Sync to Foursquare** (default Off). Posts check-ins to Foursquare when publishing. Requires a Foursquare OAuth connection. The screen describes it as a POSSE approach — Publish on your Own Site, Syndicate Elsewhere.
- **Foursquare Connection** (default Not connected). Connect/disconnect button for the Foursquare OAuth link used by import and sync.

What visitors see of a check-in's location, coordinates included, follows each post's Location Privacy setting in the block editor: Public (exact location), Approximate or Private (hidden).

Note: earlier versions showed a **Coordinate Handling** setting here. It was removed on 2026-10-06 because nothing at runtime read it — no option changed how coordinates were stored or shown.

See [Privacy and data](/post-kinds-for-indieweb/privacy-and-data/) for how privacy levels affect your site's public markup.

### Integrations tab

![Integrations tab with status cards for related plugins](../../assets/screenshots/admin-integrations-tab.png)

Status cards for related plugins — each shows whether the plugin is detected as active, with a short description and link:

- **IndieBlocks** — companion blocks for bookmarks, likes, replies, reposts.
- **Webmention** — cross-site conversations. Detected only; this plugin doesn't send or receive webmentions itself.
- **Syndication Links** — POSSE workflow support.
- **Bookmark Card** — enhanced bookmark previews.
- **Post Formats for Block Themes** — post format support in block themes; the card links to the format-to-kind mapping on the General tab.
- **WP Recipe Maker** — recipe kind support.
- **WordPress oEmbed** — embed support.

There are no settings to change here; it's a dashboard of what's installed.

### Performance tab

- **Automatic Sync** (default Off). Enables background sync (WP-Cron) for the auto-import toggles on the Listen/Watch/Read/Checkin tabs.
- **Rate Limit Delay** (default 1000 ms). Milliseconds to wait between API requests, to avoid provider rate limits.
- **Import Batch Size** (default 50). Number of items processed per batch during imports.

### Tools tab

Maintenance actions rather than saved settings:

- **Clear API Cache** — clears cached responses from external APIs.
- **Clear Metadata Cache** — clears cached media metadata.
- **Clear All Caches** — clears everything cached.
- **Export Settings** — downloads settings as a JSON file. API keys are excluded from the export.
- **Import Settings** — restores settings from a JSON export.

## Standard.site publishing (Integrations tab)

The Integrations tab carries the Standard.site publishing controls:

- A status line — whether ATmosphere is active and connected, with a link to its own settings screen where the account connection lives. Post Kinds never duplicates ATmosphere's connection, publication, or Bluesky controls.
- One checkbox per kind, controlling which kinds publish Standard.site documents **by default**. Content kinds ship checked; reaction and log kinds ship unchecked. A post's own sharing toggle (ATmosphere's, in the editor sidebar) always overrides the default, and unchecking a kind never removes records that already published — it only changes what future posts do.

See [Standard.site records](/post-kinds-for-indieweb/standard-site/) for how publishing works end to end.

## Daymark Marks

Activate Daymark and Post Kinds together to use these settings. As an administrator, send an authenticated `GET` request to `/wp-json/wp/v2/settings` and look for `pkiw_daymark_marks`. If you deactivate Daymark, Post Kinds stops registering these controls and ignores the Mark fields left on posts.

### Choose what happens to a Mark

- **Classification** (`classification`) defaults to `post-kinds`. Daymark assigns a kind to Marks it saves as WordPress posts. Like Marks use a separate, nonpublic post type and get no kind. Choose `none` to stop Daymark and Post Kinds from assigning kinds automatically. Before you switch, check [what happens to existing kinds](#what-happens-to-existing-kinds).
- **Archives** (`archives`) defaults to `include`. Choose `exclude` to omit Marks from the main kind archives, their feeds and the public Follow OPML file. WordPress still checks who can read each post.
- **Microformats** (`semantics`) defaults to `post-kinds`. Post Kinds adds microformats and can supply a missing reply or repost target on a single Mark. Choose `daymark` to leave the markup to Daymark.

### What happens to existing kinds

Switching classification to `none` leaves existing posts unchanged until you save them. On save, Post Kinds clears a Mark's only kind if it matches the taxonomy default (usually **Note**). This happens even if you chose that kind yourself.

You can still choose a different kind in the editor. For example, if **Note** is the default, a Mark with **Reply** keeps **Reply** when you edit it in Daymark.

If you also use Post Formats for Block Themes, check the kind after the first save. Post Formats can assign a kind before Daymark flags the post as a Mark. For example, a new Mark that starts with a photo and also contains a video can get **Photo** even with classification set to `none`. Editing the Mark in Daymark keeps **Photo** when **Note** is the default.

### Change archive membership

To omit Marks by default, send this JSON in an authenticated `POST` request to `/wp-json/wp/v2/settings` with the content type `application/json`. WordPress keeps the other two choices.

```json wrap
{
  "pkiw_daymark_marks": {
    "archives": "exclude"
  }
}
```

Check the response for `"archives": "exclude"`. To restore the default, send the same request with `include`.

To include one Mark while the site excludes others, send the following JSON to `POST /wp-json/wp/v2/posts/123`. Replace `123` with the Mark's post ID. You need permission to edit that post.

```json wrap
{
  "meta": {
    "_pkiw_mark_archives": "include"
  }
}
```

Use `exclude` to omit that Mark or an empty string (`""`) to follow the site setting again.

### Why a Mark still appears

Turning off automatic classification doesn't hide Marks that still have a kind. Use the archive setting to change where they appear.

Archive exclusion leaves the permalink and kind intact. A Query Loop, the Check-ins Feed block, Recent Specials or a REST request to `/wp-json/wp/v2/posts?kind=…` can still show the Mark. Use WordPress visibility settings to restrict access.

## API Connections page (Reactions → API Connections)

Where you enter credentials for the external services that power media search, imports, and syndication. Each service card shows a description, links to the provider's docs and sign-up page, the credential fields it needs, and a connection test.

![API Connections page with service credential fields](../../assets/screenshots/admin-api-connections.png)

Services on this page: **Last.fm** (API key, shared secret, plus an authorize step for scrobbling), **TMDB** (movies/TV), **Trakt** (OAuth), **Simkl** (OAuth), **TVmaze**, **Open Library**, **Hardcover**, **Google Books**, **Foursquare** (OAuth), **Nominatim** (asks only for a contact email, required by the OpenStreetMap usage policy), **Readwise** (access token), **BoardGameGeek** (API token; the page notes BGG app approval can take a week or more, and that you can paste BGG URLs into the Play Card meanwhile), and **RAWG** (API key).

MusicBrainz and Open Library searches work without keys. Saved keys display masked (`****`); re-saving the form doesn't overwrite a stored key with the mask. Keys are stored in the WordPress options table — see [Privacy and data](/post-kinds-for-indieweb/privacy-and-data/).

## Import page (Reactions → Import)

Bulk-imports your history from connected services. Shows **Active Imports** (progress of running jobs) and **Start New Import** cards per service — services without credentials show "Not Connected" with a "Configure API" link; connected services offer **Preview**, **Start Import**, and **Re-sync**. Imports run in the background via WP-Cron; an admin notice shows while imports are running, with a link to view progress.

## Webhooks page (Reactions → Webhooks)

Webhooks let external apps push events to your site so posts are created automatically as you watch, listen, or check in (for example from Plex, Jellyfin, Trakt, or ListenBrainz). The page shows, per service:

- A **Webhook URL** to copy into the external service.
- For **Plex** and **Jellyfin**, a per-service token with Generate and Rotate token buttons. Plex can't send headers, so its URL carries the token (`?token=`) and is masked like a password; query-string tokens can show up in server access logs, so rotate the token if the URL leaks. Jellyfin sends the token in an `X-Webhook-Token` request header, set on the Webhook plugin's Generic destination. Rotating a token stops the old one immediately.
- For ListenBrainz and Trakt, requests are verified with an HMAC-SHA256 signature of the body made with the site webhook secret. The `/webhook/generic` endpoint accepts that same secret as a token, but only in the `X-Webhook-Token` request header — a `?token=` query string is not accepted, since query strings can show up in server and CDN access logs.
- A **Webhook Log** of recent deliveries, and a **Pending Scrobbles** count.

## Quick Post page (Reactions → Quick Post)

![Quick Post page with media search and manual entry form](../../assets/screenshots/admin-quick-post.png)

A fast composer for reaction posts without opening the block editor: search for media (Quick Listen and similar sections) or enter details manually, and the page creates the post. It also lists your recent reactions. Available to anyone who can edit posts.

## Syndication page (Reactions → Syndication)

Shows syndication status per post once syndication services are configured — which posts were **Syndicated**, which were **Skipped**, and a "Syndicate Now" action to send a skipped post to the service. If nothing is configured, it links you back to Settings.

## Check-ins page (Reactions → Check-ins)

A dashboard of your check-in posts (the admin counterpart to the front-end Check-in Dashboard block).
