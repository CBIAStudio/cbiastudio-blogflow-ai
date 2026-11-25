# CBIAStudio Universal MCP Integration R1

**AI Connectivity** ofrece un catálogo común de operaciones de BlogFlow a través de WordPress Abilities API, Royal MCP y una API REST autenticada. Los tres conectores están desactivados inicialmente. Las operaciones usan los servicios existentes de BlogFlow, y el catálogo y los permisos se aplican en PHP aunque el conector también tenga sus propios controles.

## Activación y acceso

En WordPress, abre **CBIAStudio BlogFlow → AI Connectivity**, activa el conector deseado y anota los ID de usuario de WordPress a los que quieres conceder cada herramienta. Los campos vacíos deniegan la herramienta. Cada conector tiene un interruptor independiente de escritura y operaciones que pueden generar gasto. El ID indicado debe pertenecer al sitio y el usuario debe tener las capacidades de WordPress requeridas. Las operaciones sobre entradas comprueban además el permiso de la entrada concreta.

- **REST** usa una Application Password de WordPress por HTTPS, o una sesión de WordPress con su nonce REST. Consulta `GET /wp-json/cbia/v1/tools` para obtener el catálogo y los esquemas que puede ejecutar el usuario autenticado. Invoca una operación con `POST /wp-json/cbia/v1/tools/{tool}`, `Content-Type: application/json` y un objeto JSON como cuerpo. Envía `{}` cuando no haya parámetros. La API propia puede servir de puente a un servidor MCP externo que traduzca `tools/list` y `tools/call`.
- **Abilities** registra `cbia/{tool}` y habilita su acceso por la API de WordPress y por servidores compatibles con Abilities. Con MCP Adapter 0.7.2, conéctate a `/wp-json/mcp/mcp-adapter-default-server`. La herramienta de descubrimiento muestra las habilidades de BlogFlow y la de ejecución recibe `ability_name: "cbia/diagnostics"` y `parameters: {}` para el diagnóstico. Usa las credenciales de WordPress del usuario autorizado.
- **Royal MCP** requiere el registro de herramientas de terceros añadido en 1.5.11. En `/wp-json/royal-mcp/v1/mcp`, las herramientas nativas se llaman `cbia_{tool_con_guiones_bajos}`. Royal aplica sus políticas de conexión, solo lectura y solo borradores. BlogFlow añade sus propias concesiones y controles. Si Royal Pro importa habilidades externas por separado, el administrador puede controlar esa importación desde Royal Pro y el interruptor Abilities de BlogFlow.

WordPress 6.9.2 y PHP 8.2 siguen siendo los mínimos de BlogFlow. Las pruebas de integración local se ejecutaron con WordPress 6.9.2, PHP 8.3, MCP Adapter 0.7.2 y Royal MCP 2.0.0. [WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/) · [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter/releases/tag/v0.7.2) · [Extensiones nativas de Royal MCP](https://royalplugins.com/support/royal-mcp/add-your-plugin-tools/)

## Escritura, reintentos y auditoría

Cada escritura exige una `idempotency_key` de 16 a 64 caracteres alfanuméricos, guiones o guiones bajos. Se recomienda un UUID. Usa la misma clave al reintentar la misma operación. El sitio reclama la clave mediante un índice único antes de ejecutar, de modo que el mismo usuario recibe un conflicto 409 si repite la clave para la misma operación, incluso por otro conector. El guardado o descarte de un token de previsualización también se excluyen mutuamente para ese token. Si una respuesta se pierde, consulta el estado de la operación antes de generar otra clave.

La auditoría guarda fecha UTC, usuario, canal, operación y estado. El registro conserva las operaciones resueltas durante al menos 30 días y limpia registros antiguos en lotes. Los estados iniciados o inciertos conservan su clave. Los parámetros, el contenido, las respuestas y las credenciales quedan fuera del registro. El panel muestra las últimas 25 entradas.

Los proveedores y OAuth usan las credenciales ya configuradas en WordPress. Administra claves, endpoints de proveedor, licencia y tokens de OAuth desde sus pantallas de WordPress. Las interfaces de R1 ofrecen estado y configuración de modelos mediante campos dedicados. El material de previsualización se devuelve al usuario autorizado y su token sirve para guardar, programar o descartar esa previsualización.

Una llamada que genere contenido o pruebe una conexión puede enviar datos al proveedor configurado por el sitio. La generación de borradores y trabajos de Editorial utiliza sus controles de consentimiento, registro de uso y presupuesto. Las operaciones clásicas conservan las reglas del motor clásico. El estado de procesamiento de trabajos iniciados se consulta en el panel o con la herramienta de cola correspondiente.

## Catálogo de herramientas y parámetros

Los identificadores de esta tabla son los de REST. Para Abilities se antepone `cbia/`. En Royal se antepone `cbia_` y los guiones se sustituyen por guiones bajos. Todos los parámetros de cada fila son opcionales salvo los que llevan **\***. Las escrituras requieren además **`idempotency_key`**. Los esquemas JSON de descubrimiento contienen tipos, enumeraciones, límites y valores por defecto.

| ID | Edición | Acceso y capacidad WP | Parámetros | Descripción |
|---|---|---|---|---|
| `diagnostics` | Base y Pro | Lectura · `read` | — | Report edition and connector status. |
| `title-parse-csv` | Base y Pro | Lectura · `manage_options` | `csv` **\*** (string hasta 20000 caracteres) | Parse the first column of inline CSV with an optional header. |
| `title-check` | Base y Pro | Lectura · `manage_options` | `title` **\*** (string hasta 250 caracteres) | Check whether a title exists and resolve its current prompt profile. |
| `prompt-profiles` | Base y Pro | Lectura · `manage_options` | — | Return available profiles and the current prompt mode. |
| `prompt-settings` | Base y Pro | Escritura · `manage_options` | `profile` **\*** (string hasta 64 caracteres)<br>`instructions` **\*** (string hasta 6000 caracteres) | Set the default profile and custom instructions. Empty instructions clear them. |
| `generation-preview` | Base y Pro | Escritura · `manage_options` | `title` **\*** (string hasta 250 caracteres)<br>`post_language` (string hasta 60 caracteres)<br>`post_length_variant` (string `"short"`, `"medium"`, `"long"`)<br>`blog_prompt_profile` (string hasta 64 caracteres)<br>`blog_prompt_custom_instructions` (string hasta 6000 caracteres)<br>`include_faq` (boolean)<br>`include_practical_examples` (boolean)<br>`skip_images` (boolean · predeterminado true)<br>`images_limit` (integer 1–4) | Generate article HTML and SEO fields with a user-scoped token. May incur provider costs. |
| `preview-create-post` | Base y Pro | Escritura · `manage_options` | `preview_token` **\*** (string hasta 128 caracteres)<br>`title` (string hasta 250 caracteres)<br>`html` (string hasta 50000 caracteres)<br>`post_status` (string `"draft"`, `"publish"`, `"future"` · predeterminado "draft")<br>`post_date_local` (string hasta 16 caracteres) | Consume a preview token and save a post. Defaults to draft. |
| `preview-cancel` | Base y Pro | Escritura · `manage_options` | `preview_token` **\*** (string hasta 128 caracteres) | Discard this user’s preview and its temporary media. |
| `queue-status` | Base y Pro | Lectura · `manage_options` | — | Read checkpoint counts and the next generation event. |
| `queue-start` | Base y Pro | Escritura · `manage_options` | `titles` **\*** (lista de string hasta 50 elementos) | Start generation for explicit titles using the site’s Blog settings. May publish posts and incur costs. |
| `queue-resume` | Base y Pro | Escritura · `manage_options` | — | Resume an existing checkpoint. May publish posts and incur costs. |
| `queue-stop` | Base y Pro | Escritura · `manage_options` | — | Pause active runs and clear pending generation events. In-flight requests may finish. |
| `schedule-get` | Base y Pro | Lectura · `manage_options` | — | Read scheduling and image-fill settings. |
| `schedule-set` | Base y Pro | Escritura · `manage_options` | `interval_days` **\*** (integer 1–365)<br>`first_local` (string hasta 16 caracteres)<br>`image_fill` (boolean) | Set interval, first publication time and automatic pending image fill. |
| `image-prompt-get` | Base y Pro | Lectura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`type` **\*** (string `"featured"`, `"internal"`)<br>`index` (integer 1–4 · predeterminado 1) | Return a post image override and the configured template. |
| `image-prompt-set` | Base y Pro | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`type` **\*** (string `"featured"`, `"internal"`)<br>`index` (integer 1–4 · predeterminado 1)<br>`prompt` **\*** (string hasta 6000 caracteres) | Set or clear a specific post image override. |
| `image-regenerate` | Base y Pro | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`type` **\*** (string `"featured"`, `"internal"`)<br>`index` (integer 1–4 · predeterminado 1) | Replace an existing post image slot. May incur costs. |
| `image-fill-pending` | Pro | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`limit` (integer 1–4 · predeterminado 1) | Fill pending image slots on a Pro post. May incur costs. |
| `seo-preview` | Base y Pro | Lectura · `edit_posts` | `post_id` **\*** (integer 1–máximo WP) | Compute focus keyphrase and meta description locally. |
| `seo-reindex` | Base y Pro | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Refresh Yoast’s index for one post. |
| `provider-status` | Base y Pro | Lectura · `manage_options` | `provider` **\*** (string `"openai"`, `"google"`, `"anthropic"`, `"deepseek"`) | Read configuration status and model IDs for one provider. |
| `provider-models` | Base y Pro | Lectura · `manage_options` | `provider` **\*** (string `"openai"`, `"google"`, `"anthropic"`, `"deepseek"`) | Read up to 100 model IDs per capability from the local catalog. |
| `provider-select` | Base y Pro | Escritura · `manage_options` | `provider` **\*** (string `"openai"`, `"google"`, `"anthropic"`, `"deepseek"`)<br>`model` **\*** (string hasta 160 caracteres)<br>`kind` (string `"text"`, `"image"` · predeterminado "text") | Set the active text or image provider using an ID from provider-models. |
| `provider-test` | Base y Pro | Escritura · `manage_options` | `provider` **\*** (string `"openai"`, `"google"`, `"anthropic"`, `"deepseek"`) | Test the saved provider connection and return its public state. |
| `provider-sync-models` | Base y Pro | Escritura · `manage_options` | `provider` **\*** (string `"openai"`, `"google"`, `"anthropic"`, `"deepseek"`) | Refresh the model list from BlogFlow’s local catalog. |
| `oldposts-refresh-seo` | Pro | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`overwrite` (boolean · predeterminado false) | Refresh SEO fields on an existing post using Pro Oldposts. |
| `oldposts-status` | Pro | Lectura · `manage_options` | — | Read aggregate progress for the current Oldposts run. |
| `oldposts-optimize-title` | Pro | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Use the Pro Oldposts title optimizer on an edited post. May incur costs. |
| `editorial-jobs` | Pro + Editorial | Lectura · `manage_options` | `limit` (integer 1–50 · predeterminado 20)<br>`offset` (integer 0–10000 · predeterminado 0) | List recent jobs owned by the current account. |
| `editorial-job-status` | Pro + Editorial | Lectura · `manage_options` | `job_id` **\*** (integer 1–máximo WP) | Read progress and spend for one job owned by this account. |
| `editorial-job-control` | Pro + Editorial | Escritura · `manage_options` | `job_id` **\*** (integer 1–máximo WP)<br>`action` **\*** (string `"cancel"`, `"resume"`, `"retry-unknown"`)<br>`acknowledge_cost` (boolean · predeterminado false) | Cancel or resume a job owned by this account. Retrying an uncertain result may charge again and requires acknowledgement. |
| `editorial-budget` | Pro + Editorial | Lectura · `manage_options` | — | Read the current monthly spend, reservations and budget. |
| `editorial-memory` | Pro + Editorial | Lectura · `manage_options` | — | Read the approved site business profile. |
| `editorial-inventory` | Pro + Editorial | Escritura · `manage_options` | `full` (boolean · predeterminado false) | Queue an incremental or full index of site posts. |
| `editorial-opportunities` | Pro + Editorial | Escritura · `manage_options` | — | Queue the local scan for content opportunities. |
| `editorial-title-intent` | Pro + Editorial | Escritura · `manage_options` | `titles` **\*** (lista de string hasta 20 elementos) | Queue the Pro title-intent analysis for up to 20 titles. |
| `editorial-plan` | Pro + Editorial | Lectura · `manage_options` | `limit` (integer 1–50 · predeterminado 20) | Read prioritized plan items and their status. |
| `editorial-propose-titles` | Pro + Editorial | Escritura · `manage_options` | `count` (integer 1–20 · predeterminado 5)<br>`cluster` (string hasta 80 caracteres)<br>`language` (string hasta 16 caracteres) | Queue AI proposals for up to 20 plan titles. |
| `editorial-draft` | Pro + Editorial | Escritura · `manage_options` | `title` **\*** (string hasta 200 caracteres)<br>`angle` (string hasta 500 caracteres)<br>`length` (string `"short"`, `"medium"`, `"long"`)<br>`images` (string `"none"`, `"settings"` · predeterminado "none") | Create an Editorial plan item and queue draft generation with the configured consent and budgets. |
| `editorial-quality` | Pro + Editorial | Lectura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Read the current stored quality report for a post. |
| `editorial-review` | Pro + Editorial | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Queue the licensed quality review for a specific post. |
| `editorial-links` | Pro + Editorial | Lectura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Find local link opportunities for a post without applying them. |
| `editorial-research` | Pro + Editorial | Escritura · `manage_options` | `title` **\*** (string hasta 200 caracteres)<br>`web_search` (boolean · predeterminado false) | Queue a research brief using configured consent and optional web search. |
| `editorial-images` | Pro + Editorial | Lectura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Read the Editorial image report and slot IDs for a post. |
| `editorial-generate-images` | Pro + Editorial | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`slots` **\*** (lista de string hasta 4 elementos) | Queue generated image alternatives for listed slot IDs. |
| `editorial-refresh` | Pro + Editorial | Escritura · `manage_options` | `post_id` **\*** (integer 1–máximo WP)<br>`block_indexes` **\*** (lista de integer hasta 10 elementos)<br>`instructions` (string hasta 500 caracteres) | Queue a proposal for selected content block indexes and optional instructions. |
| `editorial-changes` | Pro + Editorial | Lectura · `manage_options` | `post_id` **\*** (integer 1–máximo WP) | Get the proposed change IDs and types for a post. Review the full proposal in WordPress before approval. |
| `editorial-change-action` | Pro + Editorial | Escritura · `manage_options` | `uuid` **\*** (string hasta 36 caracteres)<br>`action` **\*** (string `"apply"`, `"reject"`, `"revert"`)<br>`confirmed` **\*** (boolean `true`) | Change a proposal already reviewed in WordPress. Confirm the exact proposal ID before applying or reverting. |
| `editorial-search-console` | Pro + Editorial | Lectura · `manage_options` | — | Read connection and synchronization state without OAuth credentials. |
| `editorial-search-console-sync` | Pro + Editorial | Escritura · `manage_options` | — | Queue synchronization of the already connected Search Console property. |

La compatibilidad al instalar Base y Pro juntos conserva tanto las funciones clásicas de Pro como sus permisos. Las filas **Pro + Editorial** requieren Editorial activado, tablas al día y licencia válida. Operaciones avanzadas propias de las pantallas de perfil comercial, migración y borrado de datos, gestión de credenciales y OAuth, y controles de revisión de Composer siguen disponibles en wp-admin. El catálogo de R1 ofrece el subconjunto descrito en la tabla.

## Verificación local

Ejecuta las suites desde el workspace, apuntando `CBIA_REPO_BASE` a `_mcp-r1`. El guion `_tools/wp-cert/mcp-r1-integration.php` comprueba funciones de WordPress, permisos y proveedores simulados en un sitio descartable. El guion `_tools/wp-cert/mcp-r1-http.mjs` comprueba REST con Application Password y el transporte MCP de ambos conectores en loopback. La guía de staging está en `validacion/MCP-R1-STAGING.md`.
