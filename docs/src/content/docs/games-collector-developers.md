---
title: Games Collector for developers
description: "The game_ref format, identity rules, abilities, filters, REST route and catalog writer a plugin uses to work with Post Kinds and Games Collector."
---

This page is for plugin and theme developers who want to read or write game data that Post Kinds and Games Collector share. It documents Post Kinds at commit `ca0f57fa`. For what site owners see, read [Games Collector](/post-kinds-for-indieweb/games-collector/) first.

A compatible integration follows three ownership lines: Games Collector owns catalog records (`gc_game`), Post Kinds owns activities and their game references, and only Post Kinds' catalog writer creates `gc_game` posts, as drafts. Your code reads and writes game references, calls the abilities or the writer, and never inserts a `gc_game` itself.

## The game reference

Every play, wish, acquisition, review and collection item stores one game reference in the post meta key `_pkiw_game_ref`. It's a single object, registered on each post type Post Kinds covers, with a REST schema from `PKIW\Game_Ref::schema()` (`includes/class-game-ref.php`). Writing it needs `edit_post` on the post. A password-protected post drops it from REST.

```json
{
  "ids": [ { "provider": "bgg", "type": "boardgame", "id": "9000001" } ],
  "catalog": { "plugin": "games-collector", "post_id": 42 },
  "classification": "tabletop",
  "snapshot": {
    "title": "Example Game",
    "url": "https://boardgamegeek.com/boardgame/9000001",
    "year": "2024",
    "cover_url": "https://cf.geekdo-images.com/example.jpg",
    "cover_alt": "Box cover of Example Game",
    "captured_at": "2026-12-07T12:00:00Z"
  },
  "match": "selected",
  "expands": null,
  "standalone": false
}
```

- `ids` (zero or more `{provider, type, id}`): The work's provider IDs. Known pairs: `bgg:boardgame`, `bgg:boardgameexpansion`, `bgg:boardgameversion`, `rpggeek:rpgitem`, `videogamegeek:videogame`, `rawg:game`, `steam:app`, `igdb:game`. Post Kinds keeps an unknown pair as written.
- `catalog` (`{plugin: "games-collector", post_id}` or `null`): Set only when the author picked a catalog record. It's the only field that means "this is my copy".
- `classification` (`tabletop`, `card`, `dice`, `rpg`, `solo-rpg`, `journaling-rpg`, `video` or `""`): Outranks the ID-based grouping. Saving it writes the derived row `_pkiw_game_classification`.
- `snapshot` (`title`, `url`, `year`, `cover_url`, `cover_alt`, `captured_at` (strings)): The public copy at link time. It renders whenever live catalog data can't.
- `match` (`id`, `selected`, `unresolved` or `""`): How the game was matched: by provider ID, by the author's pick, or by title only.
- `expands` (`{provider, id}` or `null`): The base game an expansion expands.
- `standalone` (`true` or `false`): A standalone expansion.

Post Kinds copies some IDs into its older per-provider keys so archives keep working: `_pkiw_play_bgg_id` (BGG board games and expansions), `_pkiw_play_rawg_id`, `_pkiw_play_steam_id` and `_pkiw_play_igdb_id`. Reviews don't get those copies.

`PKIW\Game_Ref` has the helpers you need: `normalize_id()` takes a triple, a `provider:type:id` string or a provider URL; `from_url()` reads BoardGameGeek, RPGGeek, VideoGameGeek, RAWG and Steam URLs; `citation_url()` builds a provider link (IGDB has none); `sanitize()` cleans a whole reference; `same_work()` compares two; and `external_url()` drops links to your own site.

## Rules every integration follows

1. Two records are the same work only when they share a namespaced ID. The same title with different or missing IDs stays two works. Use `Game_Ref::same_work()`.
2. A game without IDs gets `ids: []`, a snapshot and an explicit classification. Never invent a placeholder ID.
3. Store ambiguity. An `unresolved` reference keeps the typed title, and your code never upgrades it to a match on its own.
4. Publishing an activity never creates, edits or deletes a `gc_game`. A catalog write is a separate, confirmed action.
5. Render live catalog data only when the record is published, has no password and the viewer may read it. Otherwise render the snapshot.
6. Output no `gc_game` permalink. Don't reuse a catalog record's featured image; use the snapshot's external cover URL.

Keep player names, scores and prices private. Use your own BGG token, never Games Collector's `GC_BGG_API_TOKEN` or Post Kinds' stored one.

## Filters

- `pkiw_games_collector_active` receives `bool`, default `defined( 'GC_VERSION' )`. Tell Post Kinds whether Games Collector counts as active.
- `pkiw_games_collector_version` receives `string` version. Override the detected Games Collector version. Catalog writes need exactly `2.0.0`.
- `pkiw_lookup_game_sources` receives `string[]`, default `[ 'bgg', 'rawg' ]`. Add a lookup source to the game route's `source` enum. Post Kinds adds `local` while Games Collector is active.
- `pkiw_lookup_game_pre` receives `null` and the `WP_REST_Request`. Return results for your source before providers run. Return the first argument unchanged for any other source.
- `pkiw_feature_flag_games_collector_catalog_writes` receives `null`. Return `true` to turn catalog writes on. The constant `PKIW_FLAG_GAMES_COLLECTOR_CATALOG_WRITES` wins over the filter, and the filter wins over the `pkiw_feature_flags` option.

A new lookup source pairs both lookup filters: register its name in `pkiw_lookup_game_sources`, then answer requests for it in `pkiw_lookup_game_pre`. `PKIW\Integrations\Games_Collector::add_source()` and `lookup()` (`includes/integrations/class-games-collector.php:166-167`) are the working example.

## Abilities

Post Kinds registers five abilities through the WordPress Abilities API, only while Games Collector is active (`includes/class-abilities-manager.php:266`).

- `post-kinds/search-games`
  - Input: `query`.
  - Returns: `results`, the public catalog records whose title matches, one per record.
  - Permission: `edit_posts`.
- `post-kinds/resolve-game`
  - Input: `ref`: an ID or provider URL.
  - Returns: The normalized `id`, `known`, `citation_url`, and `catalog`, the public records that hold that ID.
  - Permission: `edit_posts`.
- `post-kinds/link-game`
  - Input: `catalog_post_id`, optional `game_ref`.
  - Returns: A `game_ref` with `catalog` set, `match: selected` and a filled snapshot. Writes nothing.
  - Permission: `edit_posts`.
- `post-kinds/preview-game`
  - Input: `catalog_post_id`.
  - Returns: `post_id`, `title`, `provider`, `provider_id`, `min_players`, `max_players`, `age`, `time`; no permalink.
  - Permission: `edit_posts`.
- `post-kinds/create-game-draft`
  - Input: `source`, `game_ref`, optional `title`, `facts`, `new_copy`.
  - Returns: `status` (`created`, `existing` or `match`), `post_id`, and `choices` (`link`, `new_copy`) on a match.
  - Permission: The writer's gates must pass.

The four read abilities are public to MCP clients. `create-game-draft` isn't: its `mcp.public` is `false`. A numeric `source` must be a post the caller can edit. `link-game` and `preview-game` answer a record that is missing or unreadable with the same not-found error, and `link-game` returns `pkiw_game_link_mismatch` (409) when the record holds a different BGG ID than your `game_ref`.

## REST route

`GET /wp-json/post-kinds-indieweb/v1/lookup/game` needs `edit_posts`. Its arguments are `q` (the title, needed unless you send `id`), `source` (`bgg`, `rawg`, plus `local` while Games Collector is active), `type` (`boardgame` or `videogame`) and `id`. BGG lookups by ID return `min_age`, `min_play_time` and `max_play_time`, and search rows carry a `url`.

A `local` row holds `id`, `title`, `year` (from the newest public activity's snapshot), `type` (empty), `source: "local"`, `provider` (`bgg` or empty), `provider_id` and `catalog`. A missing or unreadable record answers 404 `game_not_found`.

On every REST response for a post with a game reference, Post Kinds sanitizes the snapshot and returns `catalog` as `null` unless the reader may read the linked record (`Games_Collector::filter_rest_response()`, `includes/integrations/class-games-collector.php:388`). Edit-context requests from a user who can `edit_post` get the stored value.

Outpost adds its own routes for capture; see [Log and collect games in Outpost](https://courtneyr-dev.github.io/outpost/games/#for-developers).

## Catalog writer

Call `PKIW\Integrations\Games_Collector_Writer` instead of writing `gc_game` posts. It's the only code that creates them.

`Games_Collector_Writer::gate()` returns `null` when a write may happen, or a `WP_Error` for the first closed gate:

| Code | Status | Cause |
| --- | --- | --- |
| `pkiw_catalog_writes_off` | 409 | The `games_collector_catalog_writes` flag is off. |
| `pkiw_catalog_unsupported` | 409 | Games Collector isn't active at version 2.0.0. |
| `pkiw_catalog_type_missing` | 409 | The `gc_game` post type isn't registered. |
| `pkiw_catalog_forbidden` | 403 | The user lacks the `gc_game` `create_posts` capability. |

`Games_Collector_Writer::create_draft( $request )` takes `source` (an activity post ID or a client UUID), `game_ref`, and optional `title`, `facts` (`min_players`, `max_players`, `age`, `min_time`, `max_time`) and `new_copy`. When `source` is a post ID, the caller must hold `edit_post` on that post. It returns `status` and `post_id`, or a `WP_Error`: a closed gate, `pkiw_catalog_invalid_source` (400), `pkiw_catalog_source_forbidden` (403), `pkiw_catalog_no_title` (400) or `pkiw_catalog_busy` (409, retry later).

It writes one `wp_insert_post` draft, then only `_gc_min_players`, `_gc_max_players`, `_gc_age`, `_gc_time` (`45` or `45-60`), `_gc_bgg_id` and `_gc_link` (`https://www.boardgamegeek.com/boardgame/<id>/`), each left out when 0. No terms, images or other meta. The same `source` and work return the first draft as `existing`. A record with the same `_gc_bgg_id` in any status except auto-draft or inherit returns `match` and writes nothing, unless `new_copy` is `true`.

## Live collection query

`PKIW\Catalog_Collection::render( $filter, $heading_level = 2 )` (`includes/class-catalog-collection.php:233`) returns markup for public catalog records, or an empty string. `items()` and `record_ids()` return the same set as data. The filter takes four keys:

- `attribute`: a `gc_attribute` slug or a list; a record needs every one.
- `players`: a count inside the record's player range.
- `minutes`: the record's longest play time fits.
- `unplayed`: `true` lists only records no public play links.

An unknown key or a value that doesn't parse returns nothing, so a typo never widens the list. The query returns at most 100 records and reads at most 1,000 catalog records and 2,000 activities. A record that a public activity's snapshot names shows those snapshot fields. A published, password-free record that no public activity links shows only its title and the BGG link Post Kinds' `BoardGameGeek::get_game_url()` builds from the record's `_gc_bgg_id`, typed `boardgame` (`Games_Collector::public_citation()`), never the `gc_game` permalink (contract rule 7). An ID that isn't a positive whole number gives no link, and a record in any other status shows nothing. It needs the `gc_game` post type, so it returns nothing while Games Collector is inactive.

## Where the code differs from the contract

- **The opt-in is a flag, not a setting.** The contract asks for "an opt-in setting, off by default". The code reads a feature flag from a constant, filter or option (`includes/class-feature-flags.php:38`, `52-74`), and no admin screen sets it.
- **The writer has four gates, not three.** The contract names the switch, the version and the capability. The code also checks that the `gc_game` post type exists (`includes/integrations/class-games-collector-writer.php:122`).
- **A draft can't be linked.** The contract has the caller offer "link" after a match. `link-game` accepts only a readable, published record, and the writer makes drafts, so linking a play to a draft it just created fails until someone publishes it.

## Known limits

- The duplicate check tells a user who can create catalog drafts the post ID of an existing private record.
- Micropub `q=source` returns raw post content to a token holder who can't edit the post. Collection item `gameRef` attributes are sanitized on save via `Game_Ref::sanitize()`.
- A Micropub client that creates a post with a raw, non-`mp-` property such as `price` or `players` gets it stored, and `q=source` returns it to any token holder. Outpost sends neither. This is an accepted gap.
- `Game_Ref::external_url()` drops links to the site's own hosts, multisite network and sibling sites, and Pantheon hosts when `PANTHEON_SITE_NAME` is set. Register any other custom platform or CDN host with the `pkiw_game_ref_own_hosts` filter.
- `Write_Once` settles rows with Unix timestamps (`done:<post_id>:<timestamp>`), prunes expired rows (30-day TTL) and stale pending locks daily via `pkiw_prune_write_once`, and removes all `pkiw_once_` rows on uninstall.
- `delete_post_meta_by_key( '_pkiw_game_ref' )` clears `_pkiw_game_classification` rows, and `PKIW\backfill_game_classifications()` syncs missing or drifted classification rows in bounded batches.
- Games Collector 2.0.0's own `gc/v1` REST routes and shortcode likely show password-protected games. That's unconfirmed and outside Post Kinds. Core serves a password-protected game's box-art attachment through `/wp/v2/media` and its attachment page, and Nginx/CDNs serve direct static URLs under `/wp-content/uploads/` without running WordPress PHP hooks — anyone who knows or guesses an upload filename can fetch it directly.
