# Image audit and repair

In BlogFlow, open **Update older posts → Image audit and repair**. Enter the WordPress ID of a post or page. The audit looks for missing attachments, missing or unreadable upload files and upload URLs with no attachment. It checks featured images, article images including responsive and lazy-loaded URLs, supported core image blocks and gallery shortcodes, and image fields from Yoast SEO and Rank Math. Related cards with stored image markup are checked as inline images. Remote URLs and offloaded storage outside the local uploads directory are reported as unverified.

Select **Recover original** to recreate the attachment when the original survives in the site's uploads. If the file is missing, restore it from a backup, or upload a replacement in Media Library and enter its attachment ID in **Repair this image**. Each repair requires permission to edit the content and the replacement media, and to upload media. A repair changes the selected reference only. It does not regenerate the article, overwrite another library attachment, delete any files or call an AI provider. Rerun the audit after a repair to get current slot tokens.

Preview cancellation, starting a new preview and the Editorial unused-media report preserve all uploads, including unattached generated images. The product does not assume an attachment is disposable because it has no parent. The BlogFlow activity log records WordPress image attachment deletions, protections applied to old cleanup code during mixed-version updates, and successful repairs. Entries include the attachment ID, reason or location, UTC time and WordPress user ID. The standard BlogFlow log retains the latest 2,000 lines.

## AI Connectivity

These operations belong to the Images group in both editions and start with the site's existing opt-in connector settings. Grant each operation to the relevant WordPress user.

| Operation | Parameters | Behavior |
| --- | --- | --- |
| `image-audit` | `post_id` positive integer | Read-only. Returns `post_id`, `findings` and a count `external_unverified`. Findings include `slot_hash`, `location`, `attachment_id`, a local `url` when available, and `status`. |
| `image-repair` | `post_id`, `slot_hash` (64-character token from the current audit), `confirmed: true`, `idempotency_key`. Optional `replacement_id` is a Media Library ID. Omit it or pass `0` to recover the original. | Write. Returns `post_id`, `replacement_id` and `repaired`. A stale or healthy reference is refused. |

The operation names in the [AI Connectivity setup](universal-mcp-r12.md) use the same REST catalog, WordPress Abilities/MCP Adapter and Royal MCP mappings. Each operation requires edit access to the specific content. Image repair is a write operation and is unavailable in read-only mode.

## Recovering previously lost files

Export the affected findings before changing anything. Restore February upload files and their generated sizes from a verified backup to isolated staging first. For a surviving file with no media record, recover its attachment, or upload the backup under a new attachment and replace the relevant references. Verify featured images, related cards and social previews before applying the same repairs on the live site. Keep the updated deletion protection active during recovery.
