---
title: Games Collector
description: "How Post Kinds works with Games Collector 2.0.0: who owns each record, BGG setup, wishes versus ownership, collections, privacy, and safe removal."
---

Post Kinds logs what you do with games: plays, wishes, acquisitions, reviews and collections. [Games Collector](https://wordpress.org/plugins/games-collector/) keeps the catalog of games you own. With both active, a play can point at your own copy of a game, and Post Kinds can start a catalog draft for a game you just got. Neither plugin needs the other. This page describes Post Kinds at commit `ca0f57fa` with Games Collector 2.0.0. For the data format and hooks, see [Games Collector for developers](/post-kinds-for-indieweb/games-collector-developers/).

## Who owns which data

Each plugin writes its own records, and only Post Kinds crosses into the catalog, as drafts.

| Plugin | Owns | Writes to the other's data |
| --- | --- | --- |
| Games Collector | Catalog records (`gc_game` posts), their `_gc_` fields and the game attributes taxonomy | Nothing |
| Post Kinds for IndieWeb | Activities (play, wish, acquisition, review, collection), each game reference (`_pkiw_game_ref`) and play session details | New `gc_game` drafts only, and only after you turn catalog writes on |
| Outpost | Capture on your phone: it sends posts through Micropub and Post Kinds | Post Kinds' registered `_pkiw_game_ref` and session fields, through WordPress's REST meta handling, so Post Kinds' schema and permission checks still apply. It asks Post Kinds to write catalog drafts. |
| Post Formats for Block Themes | The `status` post format for plays, wishes and acquisitions | Nothing |

Post Kinds never publishes, edits or deletes a catalog record. Publishing a play, wish or acquisition never writes to the catalog. You publish each draft yourself in Games Collector's own screen.

## What changes when Games Collector is active

Post Kinds looks for Games Collector's `GC_VERSION` constant on every page load. When it finds it:

- Game lookups gain a third source, `local`, beside BoardGameGeek (BGG) and RAWG. It searches your catalog by title and returns up to 20 published records that have no password and that you can read, sorted by title.
- Five game abilities register for AI agents and other WordPress code: search, resolve, link, preview and create a draft. [Games Collector for developers](/post-kinds-for-indieweb/games-collector-developers/#abilities) lists them.
- A play, wish, acquisition or review can store a link to one catalog record inside its game reference. On the public site, a linked play takes its title from the catalog record; the link, year and cover still come from the copy saved with the play.
- Post Kinds can create catalog drafts, once you turn that on and only with Games Collector 2.0.0. See [Add a game to your collection](#add-a-game-to-your-collection).

Linking a play to your copy happens in Outpost's play composer with **Search my library** ([Log and collect games in Outpost](https://courtneyr-dev.github.io/outpost/games/)) or through the link ability. The block editor's game search offers BoardGameGeek and RAWG only (`src/editor/kind-selector/components/KindFields.js:2666`), so the editor can't pick a library copy yet.

## When Games Collector isn't installed

Post Kinds works the same as before for games. A game reference saved on a play, wish, acquisition or review keeps its provider IDs (BGG, RPGGeek, VideoGameGeek, RAWG, Steam or IGDB) and a snapshot of the title, link, year and cover. Lookups offer BGG and RAWG. The game abilities and the catalog writer don't register.

A game reference that already links a catalog record keeps that link in the database. Visitors see the saved snapshot instead, because Post Kinds shows live catalog data only for a record that exists, is published, has no password and that the visitor may read.

## Set up BoardGameGeek

Post Kinds and Games Collector each read their own BGG token, and neither reads the other's. Use Post Kinds' token and leave Games Collector's empty.

1. Request a BGG API application at BoardGameGeek. Approval can take a week or more.
2. In wp-admin, go to **Reactions → API Connections** and open the **BoardGameGeek** card.
3. Paste the token into the API token field and save. Post Kinds stores it in the `pkiw_api_credentials` option.
4. Don't define `GC_BGG_API_TOKEN` in `wp-config.php`, and leave Games Collector's `gc_bgg_api_token` option empty.

With Games Collector's token unset, its own BGG importer stays off. Post Kinds is then the only plugin that calls BGG. Games Collector's own Add New screen still creates records by hand. While you wait for approval, paste BGG game URLs into the Play card, as the API Connections page suggests.

Known limits in the BGG and RAWG lookups:

- BGG title search labels an expansion `boardgame`. The detail lookup by ID has the right type. A fix is a tracked follow-up.
- Post Kinds caches each BGG game lookup for a week (`includes/apis/class-boardgamegeek.php:57`). A result cached before this version has no minimum age or play-time range, so a catalog draft made from it within those 7 days gets neither.
- RAWG's lookup cache key leaves out the game ID and the search text, so two different RAWG lookups can return the same cached answer. A fix is a tracked follow-up.

## Add a game to your collection

Post Kinds can turn a game you log into a Games Collector draft. It's off by default.

### Turn on catalog writes

No settings screen has this switch yet. Set it in code, in this order of precedence:

1. The constant `PKIW_FLAG_GAMES_COLLECTOR_CATALOG_WRITES`, set to `true` in `wp-config.php`.
2. The filter `pkiw_feature_flag_games_collector_catalog_writes`, returning `true`.
3. The option `pkiw_feature_flags`, with the key `games_collector_catalog_writes` set to `true`.

Post Kinds then checks, in order, that the switch is on, that Games Collector is exactly version 2.0.0, that its `gc_game` post type exists, and that you can create `gc_game` posts. The first check that fails stops the write and returns its reason; nothing is written.

### What a draft holds

Each draft is one `gc_game` post in draft status with the game's title and up to six fields that Games Collector reads: minimum players, maximum players, age, play time, BGG ID and a BoardGameGeek link. Post Kinds leaves a field out when its value is 0. Review, fill in and publish the draft in Games Collector's screens in wp-admin.

### Duplicates and second copies

Before it writes, Post Kinds looks for a catalog record, in any status, with the same BGG ID. If it finds one, it writes nothing and reports the match, so you can link to that record or confirm a second copy. A retry of the same request returns the draft it already made instead of a second one.

Games without a BGG ID (RPGGeek, RAWG or Steam games) skip that check, so two requests from two Outpost tabs can make two drafts.

### Where to add a game

- In Outpost, the play composer shows **Add to collection** after you pick a game. See [Log and collect games in Outpost](https://courtneyr-dev.github.io/outpost/games/).
- Through the `post-kinds/create-game-draft` ability, for agents and code.

The block editor has no **Add to collection** control.

**Known gap:** linking a play to a draft you just made fails until you publish the draft, because linking accepts only published records.

## Acquisitions and wishlists versus ownership

Post Kinds separates "I logged something about this game" from "I own this game".

- **A play linked to your library copy** says you own the game. Its game reference carries the catalog record and the match `selected`.
- **A play without a library pick** names the game by its provider IDs and makes no claim that you own it.
- **A wish** never keeps a catalog link. Post Kinds removes it when you save a wish, or when you change a post's kind to wish.
- **An acquisition** records that you got a game. Publishing it adds nothing to your catalog. To add the catalog record, use **Add to collection**.

The price on a wish or acquisition stays private. Post Kinds has a function that turns a wish into one acquisition draft, `Game_Activity::convert_wish()` (`includes/class-game-activity.php:146`). Nothing in wp-admin or Outpost calls it yet.

## Display and curate collections

A **Collection item** block can name a catalog game through its `gameRef` attribute. The item shows the game's link, year and cover from the saved snapshot, and its title from the live record for a visitor who may read it. It shows anything only while the record is published and has no password, with Games Collector active or not (`includes/class-catalog-collection.php:118`). A private, password-protected, trashed or deleted record shows nothing, because the item claims the copy is in your collection.

No editor control picks a catalog game yet. Set `gameRef` in the block's markup with the Code editor, or from code. Post Kinds sanitizes `gameRef` through `Game_Ref::sanitize()` when the post saves, dropping same-site links and invalid IDs, and checks the record again when the page renders.

Post Kinds also has a live catalog query, `Catalog_Collection::render()`, that lists public records filtered by attribute, player count, longest play time or unplayed status. No block calls the query yet, so it's for theme and plugin code; see [Games Collector for developers](/post-kinds-for-indieweb/games-collector-developers/#live-collection-query).

**Records no public post links.** The live query can list a catalog record that no public play, wish, acquisition or review links, but only while Games Collector is active and the record is published with no password. It then shows every visitor at most two things: the record's title and a BoardGameGeek `/boardgame/` link that Post Kinds builds from the record's BGG ID, never the record's own page. A record without a valid BGG ID shows its title alone. It shows nothing else: no cover, no year, no other field. A draft, pending, scheduled, private, trashed or password-protected record shows nothing. Collection item blocks don't use this rule; they follow the paragraph above. Every other field follows the live-data rule under [Privacy and syndication](#privacy-and-syndication).

Activities never reuse a catalog record's featured image. A play's cover comes from the external cover address saved in its snapshot. Post Kinds output never links to a `gc_game` page on your site or on a sibling site in the same multisite network.

## Privacy and syndication

- **Live data needs a public record.** A visitor sees catalog data only for a published record with no password that they may read. Anyone else gets the play's saved snapshot, and the REST API returns its catalog link as `null`. People who can edit the post see the full reference.
- **Missing and private records look the same.** A lookup of either answers 404 `game_not_found`. One exception: someone allowed to create catalog drafts learns the post ID of an existing private record when a duplicate check matches it.
- **Unlinked catalog records.** The live query shows a published, password-free record that no public post links with its title and BoardGameGeek link only, and shows a record in any other status not at all. The full rule is under [Display and curate collections](#display-and-curate-collections).
- **Session details.** The date played, minutes and session label are public. Player names and scores (`_pkiw_play_players`) are visible only to people who can edit the post, are removed from REST responses for everyone else, and never appear on the page. The exception is under Micropub source queries below.
- **Price** on wishes and acquisitions stays private, with the same Micropub exception.
- **Feeds and the fediverse.** Tests pin the game fields in microformats, RSS and Atom and ATmosphere output. For ActivityPub, the tests check the text ActivityPub builds a post from, not ActivityPub's own output. Wishes and acquisitions go to Standard.site and ATmosphere only when you opt each one in. rss.chat routes only published posts of the `post` type.
- **Micropub source queries** drop `mp-` properties, such as a price, for a token holder who can't edit the post. They still return that reader the raw post content, which includes any hand-edited `gameRef`. They also return any raw, non-`mp-` property a Micropub client created the post with: a client that sends `price` or `players` gets it stored and shown to any token holder through `q=source`. Outpost sends neither; another Micropub client can. This is an accepted gap.
- **Same-site links and custom platform hosts.** Post Kinds drops links to your own site, its uploads, its multisite network and sibling sites, and its Pantheon hosts from a snapshot. On Pantheon this needs the `PANTHEON_SITE_NAME` constant. For a custom platform or CDN domain that isn't your home, site, or network address, add it through the `pkiw_game_ref_own_hosts` filter.

Games Collector 2.0.0's own REST API (`gc/v1`) and shortcode likely show password-protected games. That's Games Collector's code, not Post Kinds', and it hasn't been confirmed. WordPress itself also serves a password-protected game's box-art image through the media REST route (`/wp/v2/media`) and its attachment page, because the image is a separate attachment post. Even when a site guard blocks WordPress attachment pages and `/wp/v2/media`, web servers and CDNs serve files under `/wp-content/uploads/` directly without running PHP hooks, so anyone who knows or guesses a private game's upload URL can fetch the image file directly. Don't upload confidential artwork to a public `/wp-content/uploads/` directory.

## Turn off or remove the integration safely

- **Stop catalog writes:** remove the constant, filter or option that turned them on. Lookups and links keep working.
- **Deactivate Games Collector:** the `local` lookup source, the abilities and the writer go away. Plays keep their game reference, and visitors see each play's snapshot. Drafts Post Kinds made stay in the database as Games Collector posts.
- **Deactivate Post Kinds:** Games Collector keeps every catalog record, including drafts Post Kinds made.
- **Delete Games Collector:** Games Collector 2.0.0 has no uninstaller, so its `gc_game` posts stay in the database. Plays show their snapshot, and the live query returns nothing. A Collection item that names a published record with no password keeps showing it, because that check reads the post row without Games Collector.
- **Delete Post Kinds:** the uninstaller removes your BGG token with the rest of `pkiw_api_credentials`, clears the `pkiw_once_` duplicate-check rows and the daily `pkiw_prune_write_once` schedule. It leaves each `_pkiw_game_ref`, `_pkiw_game_classification` and session row, the `pkiw_feature_flags` option, and every catalog draft. See [Uninstall](/post-kinds-for-indieweb/uninstall/).

Don't delete catalog records to undo a draft from a play. They belong to Games Collector: review, publish or trash them there.
