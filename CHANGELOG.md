# Changelog

## Unreleased

## 1.27.0 - 2026-12-17

- Save shared image text and preferred URLs in the active language from upload review and Gallery Detail. Changed translations are published immediately; inherited fields and decorative alt text are preserved.
- Detect concurrent edits and require Library review for existing draft or outdated translations. Requires Jyavani Core 2.3.226.

## 1.26.2 - 2026-12-17

- Explain why an image field uses its original language: the translation is missing, still a draft or needs updating. Hover, focus or tap the language badge for details.
- Keep original values separate when the Media Library opens with translated fields. Requires Jyavani Core 2.3.225.

## 1.26.1 - 2026-12-17

- Prefer current, published image translations per field and identify original-language fallbacks. Preserve intentional edits, empty alt text and older captions.
- Reuse localized metadata and aliases on renamed uploads. Separate copies keep independent file URLs.
- Support inherited URL-only thumbnails in the shared image details view. Requires Jyavani Core 2.3.224.

## 1.26.0 - 2026-12-17

- Show localized metadata in both Media Library and Gallery detail forms, including repeat saves and language-specific alt text.
- Remove the pre-upload slug prompt. For duplicate uploads, suggest the existing localized alias or original file stem instead of the new filename. Review the slug before inserting an image.
- Use the live image list for new and existing translations. Requires Jyavani Core 2.3.223.

## 1.25.1 - 2026-12-16

- Show the thumbnail's placement slug, preferred alias in the current language, or file stem. Keeping the displayed default preserves the existing URL.
- Resolve older inline images by exact registered aliases in the active language. Requires Jyavani Core 2.3.222.

## 1.25.0 - 2026-12-16

- Require Jyavani Core 2.3.221 for the shared placement editor. Keep localized slugs, captions and inherited thumbnails scoped to the current language.
- Edit inline and featured image metadata directly from the image or the CodeMirror cursor in the Core media picker. Remove the separate placement dialog and permanent editor panels.

## 1.24.0 - 2026-12-16

- Require Jyavani Core 2.3.220 and the PHP DOM extension for placement-aware editing and indexing.
- Preserve previously issued managed image URLs when the preferred slug changes.
- Customize inline and featured images per Article, Page and language without duplicating files or editing shared library metadata.
- Open placement details automatically for a single public upload. Preserve the draft slug across duplicate matches and use the original upload name for editable suggestions.
- Index identifiable image placements, show authorized uses in media details and protect published uses against permanent deletion.
- Add a dry-run audit and targeted restoration tool for missing legacy aliases.

## 1.23.0 - 2026-12-16

- Require Jyavani Core 2.3.219 for tabbed editors, shared save handling and route-scoped assets.
- Present Article and Page translations in the familiar Core editing layout while continuing to use the scoped Core content editor.
- Allow authorized editors to set each translation's created and modified timestamps independently from the canonical source.
- Keep localized list dates, sorting and date filters consistent. Preserve date-based source permalinks and timestamps for alternate-language authoring.
- Return a conflict when another editor has changed the translation or featured media, and keep navigation actions visible on mobile.

## 1.22.1 - 2026-12-15

- Use each published translation's saved timestamp as the effective modified time on localized Articles and Pages.
- Preserve the source content's modified time separately and leave its original publication time unchanged.
- Advance the translation timestamp on every save so localized frontend metadata reflects the latest editorial save.

## 1.22.0 - 2026-12-11

- Add a compact language selector to the full Core Media List without duplicating media identities.
- Project published localized titles, alt text, captions, readiness status, and media aliases for the selected list language.
- Preserve the selected language through Media List refreshes, pagination, and contextual media details.
- Require Jyavani Core 2.3.212 for the full Media List context and filter contract.

## 1.21.5 - 2026-12-11

- Require Jyavani Core 2.3.210 for the selection-only localized media picker contract.
- Keep media management actions out of the locale-specific picker while retaining localized metadata editing through media details.

## 1.21.4 - 2026-12-01

- Allow an empty localized Post or Page collection path to disable that list for the selected language.
- Preserve Core fallback paths for legacy locale mappings that omit a collection key.
- Omit disabled localized collection URLs from sitemaps, hreflang metadata, and language switchers.

## 1.21.3 - 2026-11-11

- Process Category translation saves before dashboard layout output and redirect back to the validated Category list URL.
- Allow an empty localized Category slug by deriving it from the translated name, while keeping sibling conflicts scoped to one locale.

## 1.21.2 - 2026-11-11

- Support translated Theme Section packages as the content source for file-owned homepages.
- Keep manifest-declared live homepage sections on their theme renderer while translating the remaining reviewed sections.

## 1.21.1 - 2026-11-11

- Fix category translation saves when the form omits the optional status field.

## 1.21.0 - 2026-10-23

- Add a bounded runtime adapter contract for multilingual resources owned by other plugins, including localized routing, canonical and `hreflang` metadata, and language-switcher integration.
- Expose a workspace and locale-grant helper for consumers while leaving resource authorization, persistence, editing, publication, and sitemap ownership with those consumers.
- Preserve adapter-owned public trailing slashes and bounded query state across canonical, `hreflang`, and language-switcher URLs while rejecting canonical duplicate paths and exposing stable extension capabilities.
- Leave built-in metadata and switcher handling eligible when adapter discovery or alternates fail validation, and support optional locking locale-grant checks for external resource editors.

## 1.20.3 - 2026-10-05

- Allow authorized Core authors to update ordinary articles and pages that do not have a localized-content workflow.

## 1.20.2 - 2026-10-03

- Keep the list-language selector compact in Core list headers while retaining native form association, AJAX navigation, and narrow-screen access.

## 1.20.1 - 2026-10-01

- Preserve freshly rendered Preset and widget output in dynamic Theme Sections while still applying translated semantic fields.
- Restrict Theme Section translation packages to physical renderers owned by the active theme, including the default theme when it is active.
- Clean sidebar translation state through Core's transactional resource lifecycle and add bounded orphan inspection and repair helpers.
- Clarify Shortcode Preset heading precedence and expose Collection Layout ownership throughout the translation workflow.

## 1.20.0 - 2026-10-01

- Add independent owner-labelled Theme Manager and PHP Source Editor actions for Theme Files and Theme UI Strings.
- Add contextual Theme File folder/slot navigation with validated return targets.
- Add a source-language guide and persistent locale status links to Core Customize, including direct Theme Template navigation and visible Theme Zone gadget translations.
- Rename implementation-oriented theme workflows in the UI to Customizer Text, Zone Gadget Text, and PHP Interface Strings, and mark stored resources that do not control the current frontend assignment.
- Add Source Editor runtime ownership panels with direct locale status links for Theme Templates, declared Customizer text, and active Theme Zone gadgets.
- Require Jyavani Core 2.3.164 for the installed-theme source action contract; Theme Builder remains optional.

## 1.19.1 - 2026-09-25

- Require Jyavani Core 2.3.155 for canonical Edit-action visibility on alternate-language content lists.
- Keep contextual media profile and translation controls aligned on the initial source locale so first-time metadata saves do not submit the same locale as both source and translation.
- Keep the localized media alias pattern valid under browser RegExp `v` semantics.
- Add an explicit custom-slug toggle for localized image URLs and retain the original URL when it is disabled.
- Hide the canonical source Edit action when a Core content list is displaying an alternate language.

## 1.19.0 - 2026-09-22

- Add the list-language selector to the Core Category list and display published localized category labels and paths for the selected language.
- Support compatible mixed Article, Page, and Theme Content lists through the generic `content_types` context, including Jy Builder's workspace list.
- Keep optional integrations capability-based so Content Translation and compatible list providers remain independently installable.
- Require Jyavani Core 2.3.149 for the Category list-filter contract.

## 1.18.0 - 2026-09-21

- Add an AJAX language selector beside the column control on the Core Article, Page, and Theme Content lists.
- Preserve the selected list language through filters, pagination, and translation-editor return navigation without changing the user's writing language.
- Add permission-aware Add, Edit, and View translation actions to Core content rows.
- Require Jyavani Core 2.3.148 for the shared content-list filter contract.

## 1.17.1 - 2026-09-19

- Prevent refreshed localized-media optimistic tokens from recreating an unsaved-change warning after a successful metadata save.
- Keep editable media metadata covered by the Core unsaved-change guard.

## 1.17.0 - 2026-09-18

- Move post, page, and Theme Section translation editing onto the scoped Jyavani Core Quill/CodeMirror mount contract.
- Preserve plugin-owned authorization, locale/media policy, optimistic locking, sanitization, previews, and persistence around Core-managed draft buffers.
- Add an optional revision-safe “Translate with AI” action when Jyavani AI 0.4.0 or newer is active and authorized.
- Delay mounted-editor initialization until Core dependencies are loaded and keep their canonical fields visible to the unsaved-change guard.
- Require Jyavani Core 2.3.140 for the scoped content-editor dependency and mount API.

## 1.16.9 - 2026-09-16

- Open the Core file library directly from the translation editor's Quill video toolbar so selected files can be inserted.

## 1.16.8 - 2026-09-15

- Move localized Post and Page collection landing URLs into Core's content-list sitemap while keeping translated item maps count-driven.

## 1.16.7 - 2026-09-15

- Make localized media contracts resolve canonical and downstream consumer Core layouts without environment-specific paths.

## 1.16.6 - 2026-09-15

- Include localized Post and Page collection landing URLs in the selected locale sitemap files, including empty collections.

## 1.16.5 - 2026-09-15

- Permit text-node and accessibility-label translations in hash-valid legacy Theme Section HTML while preserving structural and executable bytes.

## 1.16.4 - 2026-09-15

- Rebase the shared media form's unsaved-change guard after localized metadata initialization to prevent an immediate false warning.

## 1.16.3 - 2026-09-14

- Replace an absent localized featured-media image with a translated empty-state placeholder instead of rendering a broken image.

## 1.16.2 - 2026-09-14

- Keep localized featured-media previews anchored to the post's actual source language.
- Add synchronized Quill and CodeMirror modes to the translation editor and connect the video toolbar to the Core file picker.
- Batch localized media metadata for gallery cards and replace request-time migration DDL with a lightweight schema check.
- Require Jyavani Core 2.3.122 for bounded modal loading and read-only modal concurrency improvements.

## 1.16.1 - 2026-09-14

- Serve localized media aliases as cacheable image responses from one contained public file instead of redirecting to the original filename.
- Support GET, HEAD, conditional requests, and byte ranges through the Core 2.3.121 public media response contract.
- Reject aliases for private, external, missing, symlink-backed, or otherwise unmanaged media.

## 1.16.0 - 2026-09-13

- Lock contextual media metadata editing to the active content language while keeping original-language classification read-only.
- Guide editors to reuse one physical image across languages with review-first selection and visible readiness diagnostics.
- Use the active translation locale as the source for contextual uploads and preserve source metadata through server-authoritative mutations.
- Add optional per-language media URL aliases that resolve to the same stable media identity without renaming or duplicating files.
- Refresh optimistic media state after saves, preserve locale availability for inherited media, and retain stable media IDs on inline images.
- Require Jyavani Core 2.3.116 for review-mode selection, duplicate detection, extension badges, and refreshed mutation responses.

## 1.15.2 - 2026-09-12

- Synchronize the metadata language selector and editor pane when the original metadata language changes.
- Keep original Core metadata separate from alternate translation drafts during source-language reclassification.
- Limit source metadata language choices to locales the current editor can modify.

## 1.15.1 - 2026-09-11

- Place localized collection paths directly below the Core Post and Page list settings.
- Use one responsive language selector so large locale sets remain compact and accessible.
- Preserve every locale input in the Site Settings form while switching the visible language pane.

## 1.15.0 - 2026-09-11

- Add independently configurable Post and Page list paths for each translated locale.
- Keep localized collection routing, pagination, canonical URLs, hreflang links, and language switching aligned.
- Require Jyavani Core 2.3.114 for validated collection path filters and locale-aware list bases.

## 1.14.4 - 2026-09-11

- Keep default-language hreflang and language-switcher URLs canonical when generated from translated post and page overlays.

## 1.14.3 - 2026-09-10

- Default unprofiled media to Core's Content Default Language while retaining the picker locale only as the active metadata view.

## 1.14.2 - 2026-09-10

- Represent all-locale media availability with checked disabled controls while keeping explicit locale subsets editable.
- Preview inherited source thumbnails in translated content without emitting empty image requests.
- Keep translated slug fields valid under current browser regular-expression semantics.

## 1.14.1 - 2026-09-10

- Keep selected media-availability locales persisted by switching the policy automatically when locale checkboxes are used.
- Unify original and alternate media metadata in one language-switched editor.
- Match the Core Quill toolbar and open the canonical contextual media modal from translated post content and featured-media controls.

## 1.14.0 - 2026-09-10

- Add source-language-aware media profiles, reviewed localized metadata, explicit availability, and distinct inherited/text/decorative alt semantics.
- Add atomic locale-specific featured media selection for post and page translations while preserving Core's YouTube-first display policy.
- Integrate localized media with Core mutation and lifecycle transactions, purge protection, default-locale preflight, uninstall, and export format 7.
- Lock and optimistically validate media profile, availability, and translation rows; protect source-language reclassification with old/new locale grants and explicit translation conflict checks.
- Carry picker availability diagnostics into post/page draft UX and add transaction-safe media-translation deletion.
- Require Jyavani Core 2.3.108 and its generic media extension contract.

## 1.13.2 - 2026-09-02

- Separate default writing-language preferences from explicit user and role locale edit grants.
- Keep every Core-readable language representation visible while rendering unassigned locales read-only.
- Record the last translation actor in `post_translations.updated_by` without changing Core ownership.
- Require locale grants for canonical source mutations and block inconsistent ownership changes in active multilingual workflows.

## 1.13.1 - 2026-09-02

- Extend assigned-language author workflows to Pages and localized Theme Template dashboard representation.
- Localize canonical Category labels and links through optional Core adapters while preserving owner-scoped mutations.
- Reauthorize category translations under ordered transaction locks and reject ambiguous localized sibling paths.
- Require translation workspace access before assigning or applying an alternate author writing language.

## 1.13.0 - 2026-09-02

- Add reviewed Theme Zone text translations with explicit widget schemas, source fingerprints, and optimistic editor state.
- Add bounded physical PHP discovery and reviewed translations for theme-owned UI strings.
- Integrate locale-safe Theme Builder return navigation and generic Core URL contracts.
- Export and uninstall both new plugin-owned resource types.
- Add per-author writing-language defaults to Translation Settings.
- Keep the default locale canonical in `posts`, store alternate-language authoring as a translation, and track source publication independently.
- Offer the site default and other enabled languages as translation targets while excluding the authored source language.
- Route alternate-locale authored posts to their locale URL until a reviewed default-language translation is published.
- Use a published default-language translation for unprefixed URLs, collections, search, hreflang links, and language switching.
- Reject translated slug conflicts, quarantine failed source synchronization as draft, and block unsafe locale or plugin removal while alternate-language sources remain.
- Display published post titles, links, and editor actions in each dashboard user's configured writing locale.

## 1.12.2 - 2026-08-20

- Honor host-provided locales for search forms, translated-field matching, result overlays, pagination, and canonical URLs.
- Align workspace routes and translation mutations with Core's dynamic permission policy.

## 1.12.1 - 2026-08-13

- Initialize assigned homepage context for localized homepage switching and metadata.
- Keep localized post-category labels and URLs from replacing the current post's document metadata.

## 1.12.0 - 2026-08-11

- Start Shortcode Preset translations from the Core source editor and retain the standalone page as a status overview.
- Add per-Theme-Template locale controls to the Core Theme Section renderer editor.
- Focus the selected section in the package editor and return to its source renderer.
- Load active-theme styles in sandboxed source and translated section previews.
- Keep preview scripts disabled while allowing same-origin theme fonts and removing script elements from preview documents.
- Remove dormant directory-page routing that is outside the supported plugin scope.

## 1.11.0 - 2026-08-11

- Harden Shortcode Preset kicker mutation, source concurrency checks, and schema failure handling.
- Apply localized kickers through Core's render-time contract and live-preview extension point.
- Make preset translation deletion atomic with source deletion and add legacy orphan repair.
- Display translated management titles and register Indonesian and German admin strings.
- Preserve automatic, hidden, and custom source heading states across editor saves and previews.
- Track plugin-owned UI seeds for safe updates and uninstall, and use accessible NewNotif confirmation.

## 1.10.0 - 2026-08-11

- Add reviewed Theme Section package translation management.
