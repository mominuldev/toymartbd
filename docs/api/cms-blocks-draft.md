# Section builder: saving the whole draft

Page Builder v2 (Phase 10). The editor holds the whole page and saves it in one request, instead of one
request per block. Extends `cms-blocks.md`; publishing, checks and schedules are in
`cms-blocks-publishing.md`.

`{layout}` is `/api/v1/admin/content/home` or `/api/v1/admin/content/pages/{id}/layout`. Reading needs
`content.view`; everything below needs `content.manage`.

## The draft

`cms_layout_drafts` holds one row per layout: `lock_version`, `updated_by`, `saved_at` and the editing
lock. The first write creates it; until then the draft reads as version 1. The sections stay in
`cms_blocks`.

`GET {layout}` also returns:

| Field | |
|---|---|
| `lock_version` | goes up with every change to the draft, whichever endpoint made it |
| `saved_at`, `saved_by` `{id, name}` | the last change, null before the first |
| `lock` `{name, mine: false}` | who is editing now, or null. Whether it is *this* tab is known only from `POST {layout}/lock` |
| `schedule` | the waiting scheduled publish, or null |
| `schedule_failure` `{publish_at, reason}` | the last scheduled publish, when it failed; null again once something is published or scheduled. `reason` is a sentence for the editor |

### `PUT {layout}/draft`

```json
{ "lock_version": 7, "blocks": [ { "uuid": "…", "type": "faq", "label": null, "content": {},
  "is_enabled": true, "show_en": true, "show_bn": true, "show_mobile": true, "show_desktop": true,
  "starts_at": null, "ends_at": null } ] }
```

- The array is the whole draft in page order, at most 200 sections. Sections are matched by `uuid`: an
  unknown one is added (the client makes the uuid), a missing one is removed. Sending a removed uuid
  again (undo after a save) brings the section back under the same identity.
- `200` returns the same document as `GET {layout}`. `lock_version` goes up by one when something
  changed and stays when nothing did.
- `422`: a uuid of another layout, a repeated uuid, a changed `type`, or a value the draft rules refuse.
  Fields are `blocks.{index}.…`, e.g. `blocks.0.content.slides.0.headline`.
- `409` `draft-conflict`: `lock_version` is not the current one. Nothing is written, and the `draft`
  member is the current draft in full. To keep one's own work, save it again with `draft.lock_version`.
- Text comes back trimmed and rich text sanitised, so an editor keeps its own copy of what is being
  typed rather than replacing it with the response.

### Draft rules and full rules

A draft accepts unfinished work. `BlockSchema::draftRules()` derives its rules from the type's `rules()`:

| Dropped | Kept |
|---|---|
| `required` and its variants, minimums, number ranges (`min`, `max`, `lte`), whether a referenced record exists | types, maximum lengths and list sizes, link and video formats, choices |

`normalizeDraft()` stores the value as typed (a rating of 45, an empty limit, a proof row with photos
only) where `normalize()` would drop it or put a default in its place.

A section naming an image, product, category or brand deleted since therefore saves; the full rules
report it. Content equal to what is stored is not checked again.

`StrictBlockValidator::errors()` applies the full rules to a stored section or snapshot. Publishing uses it
to refuse unfinished sections, and the preview to leave them out. The older per-block endpoints still
validate with the full rules.

### Writing the draft in code

Every Action that changes or publishes the draft calls `CmsLayoutDraft::lockFor($layout)` first in its
transaction, which makes writers of one layout wait for each other, then `bump()` when it changed the
blocks. Code that skips this lets an open editor overwrite the change unseen.

## The editing lock

It tells people about each other; it does not protect data (`lock_version` does), and a save without it
is accepted.

- `POST {layout}/lock` `{ token, force? }` → `{ name, mine, lock_version }`. `token` is a uuid per browser
  tab. Repeat it every 30 seconds; the lock lapses after 90. When another tab holds it, `mine` is false
  and `name` is that editor; `force: true` takes it over. A higher `lock_version` means the holder saved.
- `DELETE {layout}/lock` `{ token }` → `204`, and releases only that tab's lock.

## Storefront preview

`GET /storefront/content/home/preview` and `/content/pages/preview` leave out a section that fails its full
rules. With `editor=1` (the builder's canvas) such a section keeps its place as
`{ id, type, incomplete: true }`. A switched-off section, whatever its schedule, comes as its full block plus
`hidden: true`, which the canvas draws dimmed; when it is unfinished or has nothing to draw it is only
`{ id, type, hidden: true }`. Sections hidden in the language, and switched-on ones outside their schedule,
are left out either way. The live endpoints refuse `editor` with a
400 and never return either form.
