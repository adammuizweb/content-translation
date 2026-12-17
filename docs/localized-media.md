# Localized Media

Localized media is available in Content Translation 1.14.0. Content Translation 1.17.0 requires Jyavani Core 2.3.140 or newer for the scoped Quill/CodeMirror mount API. Core also provides contextual media admin hooks, mutation metadata, resource lifecycle events, `media_data`, `featured_media`, stable featured-media IDs, and bounded modal loading.

## Metadata model

- Core `media.title`, `alt`, `caption`, and `credit` remain the asset's original metadata. They are not assumed to be English or the site default language.
- `metadata_source_locale` records the language in which that original metadata was authored, independent of the site default language.
- New media profiles uploaded from a Content Translation picker use that editor's content locale as the original metadata language. Standalone Media Library uploads continue to default to Core's Content Default Language.
- Availability is either `all` locales or an explicit non-empty locale set.
- The all-locales policy displays every locale checked and disabled to reflect effective availability. Choosing selected locales enables the controls for an explicit subset.
- Alternate metadata is reviewed independently as draft or published and is overlaid only when its source fingerprint is current.
- Profile availability and each locale translation carry optimistic editor tokens. Saves lock those rows and reject stale submissions.
- Reclassifying the source language requires grants for both the old and new source locale. A locale with an existing translation cannot become the source until that translation is deleted in a separate save.
- A nullable translated field inherits the original value. For alt text, `inherit`, translated `text`, and intentionally empty `decorative` are distinct states.
- Private, trashed, deleted, and locale-incompatible assets are never rendered as localized featured media.
- Picker data reports `ready`, `source_fallback`, `draft`, `stale`, or `unavailable`, with a localized badge label and human-readable source/target language names.
- Media Library has one preferred alias per language. Additional placement and historical URLs may identify the same managed public file. Every `(locale, slug)` has one owner. Private, external, missing, symlink-backed, and otherwise unmanaged media cannot receive new aliases. Legacy external redirects apply only while the preferred alias remains active.

## Placement workflow

In Article and Page editors, uploading a single public image opens its placement
details automatically, even when the upload matches an existing asset. For a
batch or a gallery selection, first pick the desired image. Choose **Use image**
to insert the draft. Only saving the content commits the placement and URL.
**Save Metadata** is a separate, explicit Library action during upload review
or Gallery Detail. It updates the active language and its preferred URL without
inserting the image. Changed translated fields are published; inherited values
stay inherited. Existing drafts and outdated translations must be reviewed in
the Media Library first. **Back** discards only unsaved edits.

Upload requires only a file. Check **Create a new copy if this image already exists**
before choosing files to create independent records for that batch. An explicit
copy keeps its own file URL unless the author changes the suggested slug, so it
does not compete for the original image's alias. Review the slug in **Image details**.
A new descriptive filename suggests a title and slug. For a confirmed duplicate,
the preferred alias in the current language wins, otherwise the stored name
without the generated suffix supplies the suggestion. A renamed upload never
replaces the title of a reused image. Generic camera names retain the library
fallback. Clear the slug to reuse the existing URL. Alt text and captions start from the localized projection, not
filename keywords. Credit stays shared. Upload processors may change bytes or
format; Core compares the final file hash and access policy before reuse.

The editor resolves each field separately: an intentional placement value,
then the current published library translation, then original metadata. A badge
identifies fields using the original language. When no language profile exists,
existing files use the site's content default as their original language. Draft
and stale translations remain reviewable in the library only. Explicit empty
alt text stays empty. For legacy images, distinct article text is retained;
verbatim source copies can be replaced by the published translation on review.
`data-media-overrides` records which fields were customized on subsequent edits.

Inline metadata is a snapshot in the article body. `data-media-id` identifies
the file; `data-media-usage` identifies an occurrence within this post and
language. `data-media-slug` requests a placement URL. The editor keeps a
working fallback `src` while the new alias is pending. The `post_content`
filter projects the alias only when post, locale, placement, media ID and
registered slug match. Themes rendering raw HTML without this filter see the
fallback. Click an image in the rich editor, choose its occurrence under
**Images in this content**, or put the cursor in its CodeMirror tag and
choose **Edit image** (Alt+Enter). The same Core picker
edits a featured image from its thumbnail preview. The slug field shows the
placement slug, then the preferred alias in this language, then the file stem.
Leaving the displayed default unchanged preserves its actual URL and creates no
placement alias. Editing inherited metadata keeps inheritance enabled.
Removing an inline image affects only that occurrence.
Insert the image again instead of copying an existing placement key.

Migration 0007 seeds `ct_media_urls` from preferred aliases and indexes
identifiable existing Article/Page placements in `ct_media_usages`. It does
not infer missing URLs from untrusted HTML. When editing a URL-only image,
Core can recover a unique, authorized library match. The plugin resolves exact
registered aliases in the current language. An unmatched URL can still have
its title, alt and caption edited, but cannot receive a new media alias.
A save replaces the post/locale index in
the same transaction as the content. New permanent aliases require media
update permission, workspace access and a locale grant. Saving a draft can
reserve a URL for a public image; it does not publish the article. Removing
a placement or changing its slug never reassigns a URL. Trash, visibility,
availability and managed-file checks still apply on every image request.

## Auditing an older broken link

From the installed CMS root after migration, inspect the relevant media ID
and language. The example below uses synthetic values:

```sh
php plugins/content-translation/tools/media-audit.php --media=42 --locale=id
php plugins/content-translation/tools/media-audit.php --media=42 --locale=id --restore=campus-library
```

The second command is also a dry run. Verify the exact published placements,
image, current preferred alias and missing owner. After backup and approval,
repeat the second command with `--apply`. The tool rejects conflicting owners,
ambiguous IDs and unavailable files. It adds an alias and missing usage index
entries only. Verify both URLs return the same file and the article still
has its intended alt text. Repeating an exact restoration is idempotent.

## Featured media

Each post or page translation may inherit the source thumbnail, select a stable media ID, or suppress the thumbnail. Optional alt and caption values are use-site overrides, including an explicitly empty override.

When Core can match an inherited URL-only thumbnail to one accessible managed image, the translation editor offers **Edit image**. Saving the translation checks the current source again and stores metadata only for this language. The selection stays inherited and the source post retains its original URL and media ID.

Incompatible media may be retained while the translation is a draft. Publishing validates the selection again under the same transaction locks as the text translation. Text and featured selection share one optimistic editor state and commit or roll back together. Deleting a translation removes its selection in the same transaction.

The Core-mounted editor opens its contextual picker with `selection_mode=review` and exposes locale diagnostics to Content Translation's adapter. An incompatible featured selection is warned immediately, and an incompatible inline image is not inserted. Inline images retain a stable `data-media-id` when Core returns an ID. Article pickers identify their consumer as `post`; Page pickers use `page`. Core owns only the draft buffer and editor engines; locale policy, authorization, optimistic state, sanitization, and persistence remain plugin-owned.

Core's YouTube thumbnail remains first in display-image precedence. Localized featured selection controls only the featured-media branch used when no valid YouTube thumbnail is available.

## Lifecycle and export

Trash retains localized media data and restore resumes it. Permanent purge is blocked while a published localized representation actively selects the media; otherwise safe draft/orphan selections and all plugin-owned media metadata are removed in the Core purge transaction.

The standalone Media Library keeps full source-language reclassification and availability controls. The Core placement pane is scoped to the content language and includes the optional URL slug via `media_placement_fields`. One physical file serves all languages; only metadata is localized, and files are not renamed.

Library detail forms share one localized editor. Opening a record from a filtered list fixes the language to that selection. The plugin reads and submits only the enclosing form's fields and refreshes its state after a successful save. An inherited value, an explicitly empty value, and decorative alt text remain distinct. These library settings are separate from article placement edits.

An alternate media translation can be marked for deletion in that shared panel. The deletion is checked against its optimistic token and is applied only when the CSRF-protected Core metadata form is saved; Core metadata is never deleted.

Core's `media_mutation_response` filter is used to append refreshed profile and active-translation optimistic tokens to the refreshed `media` response. The detail form consumes those tokens from `media:updated`, allowing repeated saves without accepting stale writes. This requires the upcoming Core response/filter contract described above; persistence remains in Core's existing transaction and authorization lifecycle.

Export format version 8 contains media profiles, selected availability locales, media translations, preferred aliases, the URL registry, usage index, localized featured selections, and diagnostic Core media identity. No importer is provided.

Localized-media hooks and post columns remain inactive when the Core media contract is unavailable. The manifest requires Jyavani Core 2.3.122 or newer.
