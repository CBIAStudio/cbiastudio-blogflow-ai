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
