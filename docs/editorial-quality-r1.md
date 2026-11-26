# Editorial quality and External AI R1

## Quality and generation

The shared article validator treats the preferred word range as a target and leaves complete HTML intact. Missing content, broken structure, orphaned headings, unresolved markers, abrupt endings and unrepaired provider truncation hold generated content for review. The report is available in previews and in the locked `_cbia_article_quality` post metadata. Titles and article content remain independently editable. The existing generation flow uses at most one corrective text request, with tail continuation when a complete prefix can be preserved. Saving or publishing reviewed work remains an editor decision.

Generated articles can include a trailing `CBIA_SEO` JSON comment in the original provider response. BlogFlow extracts a separate SEO title, focus phrase, description and excerpt. Yoast and Rank Math receive the applicable fields. Estimates are no longer written into Yoast's score fields. A score may remain pending until analysis in the editor. Yoast and Rank Math retain control over canonical URLs, indexability and schema.

## External authors

Opt in to a transport and grant each tool to the WordPress user in **AI Connectivity**. Draft writing and publication are separate permissions. Paid mode is unnecessary for this workflow. The unified tool catalog provides schemas through authenticated REST, WordPress Abilities with MCP Adapter and Royal MCP.

| Operation | Input |
| --- | --- |
| `external-article-context` | Optional title. Returns editorial language, resolved content instructions, profile, length targets, image instructions, categories, tags and timezone. Approved Editorial memory requires the applicable Pro permissions. |
| `external-article-validate` | Required `title` and `content_html`. Optional `post_id`, `featured_attach_id`, `excerpt`, `seo_title`, `focus_keyphrase`, `meta_description`, `category_ids`, `primary_category_id`, `tag_ids` and `sources`. Returns sanitized HTML, diagnostics and the current revision for edits. |
| `external-article-save` | Same content fields. Requires `confirmed: true` and an `idempotency_key`. Optional `post_status` defaults to `draft`. For updates send `post_id` and `expected_revision`. For scheduling send `future` and a local `post_date_local` in `YYYY-MM-DDTHH:MM`. A supplied `slug` applies only when creating the article. |

Use existing article search, title checks, prompt profiles, calendar and Editorial proposal tools to plan the article. Attach images via authorized WordPress Media Library uploads, provide the featured attachment ID and include local URLs in the HTML. Email addresses, credentials and arbitrary private metadata are outside the tool contracts. A blocked new article can be saved as a draft. A blocked update preserves the live article. External URLs and supplied sources are not fetched by the local validator and should be reviewed before publication.

## Media

See [image audit and recovery](image-lifecycle.md) for existing tools. In **Update older posts**, the audit now lists local image MIME type, dimensions and size. Estimate the savings before saving an optimized copy. Original attachments and existing content references are preserved. Use the returned ID if you choose to use the new copy. Conversion preserves image dimensions, favors WebP and uses the original supported format when conversion gains nothing or has no compatible encoder. The server must support the requested codec. The `cbia_media_optimization` filter accepts `quality`, `target_bytes` and `mime`.

| Operation | Input |
| --- | --- |
| `image-optimize-preview` | `attachment_id`. Returns the local estimate without saving a copy. |
| `image-optimize` | Up to ten `attachment_ids`, `confirmed: true`, `idempotency_key`. Returns the optimization result for each image. |
| `image-reconcile` | `post_id`, `confirmed: true`, `idempotency_key`. Reconciles legacy inline BlogFlow attachment IDs with a resolvable local URL. |

## Staging and rollback

Back up the staging database and uploads. Install the Base ZIP and the Pro ZIP through WordPress when the site uses Pro. Verify the versions and activate the connectors only for authorized fixture users. Run `wp eval-file tests/wp-integration/editorial-quality-r1.php` and the image lifecycle regression against a loopback copy. These tests use synthetic content and block outgoing provider calls. To roll back, reinstall the previous validated editions together and restore the staging backup if needed. The previous versions must be at least Base 3.1.2 and Pro 4.1.2 to retain both image cleanup protections.

## Release closure

WordPress 7.2 RC3 and PHP 8.6 are covered by the staging matrix. The release-closure fixture uses 15 synthetic historical posts sharing a local attachment, a newer external media edit, and three scheduled posts written through the separate transports.

- `external-source-check` accepts up to six `sources` and requires the site's administrator grant for that operation. It sends a HEAD request to a verified public HTTPS address under the site's HTTP policy. It strips query strings and fragments, pins the validated IPv4 address, and reports redirects without following them. An accessible URL establishes reachability. Editorial review establishes whether the source supports an assertion.
- `external-article-context` returns public pages and the publication interval. Supply `title` to check exact duplication and, when Pro Editorial's inventory is active and the user can configure Editorial, receive ranked topic matches. A match is a review suggestion.
- `external-article-save` accepts an optional `plan_item_uuid` for authorized Pro Editorial users. Check `linked_to_plan` in the result. Use `editorial-plan` and `editorial-inventory-status` to see plan and inventory status.
- `editorial-link-propose` can take a published `target_id` with the chosen source posts. Review and apply the selected contextual links through the existing proposal tools. Undo touches only selected applied links where their content still matches.
- `image-copy-swap` accepts `original_id`, up to 15 `post_ids`, `confirmed: true` and an `idempotency_key`. Use `restore: true` to reverse the selected references. The Media Library retains both files. In **Update older posts**, the same audit shows **Use optimized copy in this post** or **Restore original image in this post** for the eligible attachment.
- `image-reconcile` uses the existing local URL in the markup as evidence. It synchronizes matching Gutenberg IDs, lazy attributes, Composer fields, image descriptions, stale pending rows and related Yoast/Rank Math fields without replacing newer independent values. Ambiguous mappings are kept for review. Yoast reindexing uses its per-post indexable watcher and respects Yoast's environment policy.

### Reproduce the staging test

On disposable loopback WordPress, enable BlogFlow, Yoast, MCP Adapter and Royal MCP with a staging account. Use the existing REST Application Password and Royal bearer credentials from an isolated JSON file. Run `wp eval-file tests/wp-integration/release-closure.php <fixture-output>`, then run `node _tools/wp-cert/editorial-r1-e2e.mjs <loopback-url> <auth-json> <fixture-output> <agent-results> <mcp-sdk-directory> create` from the workspace. Run the PHP fixture again with `publish-agent-fixtures <agent-results>`, then run the Node client with the same arguments and `public` as the final argument. The cron fixture makes only its own scheduled posts due and invokes the real WordPress callback.

### Published Base fallback

If WordPress does not yet offer Base 3.1.2, obtain the [official Base 3.1.2 ZIP](https://downloads.wordpress.org/plugin/cbiastudio-blogflow-ai.3.1.2.zip). Verify SHA-256 `75ec00d21f8ae9c88f6621daf150834ab1f0a16350809168822f0e5dd8ba63b6`. Back up the site and, with deployment authorization, use **Plugins → Add New Plugin → Upload Plugin** and choose to replace the installed copy. Verify Base and Pro remain active and keep the previous official ZIPs available. This procedure installs the published hotfix, while the 3.2.0 and 4.2.0 candidates are for staging review.
