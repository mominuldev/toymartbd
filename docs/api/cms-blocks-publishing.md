# Section builder: checks, compare and scheduled publish (page builder v2, P10)

Part of the homepage and page builders ([cms-blocks.md](cms-blocks.md)); the draft save and the
editing lock are in [cms-blocks-draft.md](cms-blocks-draft.md). `{base}` is `/content/home` or
`/content/pages/{id}/layout` under `/api/v1/admin`. Reads need `content.view`, writes
`content.manage`.

| | |
|---|---|
| `GET {base}/check` | `{ lock_version, next_version, errors: Problem[], warnings: Problem[], changes: Comparison\|null, schedule: Schedule\|null }`. `changes` (live → draft) is null before the first publication |
| `GET {base}/compare?from=&to=` | `Comparison`. Each side is `live`, `draft` or a version's **id** (not its number). Another layout's version is a 404. `live` before the first publication is an empty page |
| `POST {base}/publish` | `{ note?, lock_version? }` → 201 `CmsLayoutVersion`. 409 `conflict`: nothing to publish. 409 `draft-conflict` (with `draft`): the draft is no longer at `lock_version`. 422: a blocking problem, `errors[].field` = `blocks.{index}.content.{path}` |
| `POST {base}/schedule` | `{ publish_at, note?, lock_version? }` → 201 `Schedule`. Refused for the same reasons as publish; 422 on `publish_at` when it is not in the future or is over a year away |
| `DELETE {base}/schedule` | 200 `{ cancelled }`, false when nothing was waiting (it may have been published in the meantime) |

```
Problem    = { uuid, type, label, path, message }          all but message may be null
Ref        = { uuid, type, label }
Comparison = { added: Ref[], removed: Ref[], moved: (Ref & { from, to })[],
               changed: (Ref & { changes: { path, from, to }[] })[] }
Schedule   = { id, publish_at, note, created_by: { id, name } | null }
```

## Checks (`LayoutChecker`)

The draft saves half-finished sections, so completeness is checked when publishing. Only
switched-on sections count.

- **Error** (blocks): a section that fails its type's schema and is **new or changed since the live
  version**. Any setting counts as a change, the internal label included; a move alone does not.
- **Warning**: the same failure in a section that is live and untouched. An old section must not
  hold back an unrelated edit.
- **Other warnings**: an empty page, or everything switched off; English copy without Bangla; an
  image described neither in the section nor in the media library; an image section without an
  image or a video reel without videos; an end time that has passed or is before the start; hidden
  in both languages or on both device sizes; the last scheduled publish failed (with the reason,
  until something is published or scheduled again).

Missing Bangla and missing alt text give one warning per section, with the count; `path` is the
first such field. `path` is relative to `content` (`slides.0.headline`), or the name of a setting
(`ends_at`, `show_en`, `show_mobile`). A problem without `uuid` is about the whole page. Messages
are in the request's locale; a recorded failure reason is in the server's default one.

Seeders and the one-off page conversion call `PublishLayout` without the checks.

## Compare (`LayoutComparer`)

Sections are matched by `uuid`. A setting's `path` is its name (`is_enabled`, `starts_at`), content
is `content.…` down to the field; a list item that only one side has is given whole. `moved` is the
**smallest** set of moves, so dragging the last section to the top is one move; `from` and `to` are
1-based positions. Key order and keys a block type gained after a version was published are not
changes.

## Scheduled publish

`cms_layout_schedules`: `blocks` is the draft **frozen when it was scheduled**; later edits are not
part of it. One waits per layout (`pending_placement` is unique), and scheduling again replaces it.
`publish_at` follows the block windows: ISO 8601, and without an offset Asia/Dhaka wall-clock time;
stored and returned in UTC.

`toymart:content:publish-due` runs every minute (`onOneServer`). Each due schedule gets its own
transaction and ends there, in one of:

- `published`: the snapshot became the next version, by the editor who scheduled it, through the
  same `LayoutPublisher` as publish-now (cache, media usages and storefront revalidation
  included). If it was already live, no version is added. The draft is never touched.
- `failed`: the checks no longer pass (an image was deleted since) or an unexpected fault.
  `failure_reason` is stored and logged, and `GET {base}/check` shows it. **Never retried**: the
  editor schedules again.
- `cancelled`: by the editor, by a newer schedule, or because **any** new version went live first,
  by publishing or by revert-and-publish (`CmsLayoutVersion` cancels it on create), or because the
  page was archived. Restoring a
  version to the draft only leaves the schedule in place.

A version that was committed counts as published even when a step after the commit fails (the
storefront job could not be queued): that is reported, and Laravel's own cache is cleared either way.
A fault while recording one schedule's failure is reported and the others still run.

Every writer locks the layout's `cms_layout_drafts` row first, then the schedule.
