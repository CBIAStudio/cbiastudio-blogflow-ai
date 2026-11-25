# CBIAStudio Universal MCP Integration R1.1

R1.1 conserva los conectores y los permisos de R1. La guía [Universal MCP R1](universal-mcp-r1.md) describe cómo autenticar los tres transportes, conceder herramientas y consultar la auditoría.

## Cambios del contrato

- `preview-create-post` sigue guardando como borrador cuando se omite el estado. Para publicar o programar, envía `confirmed: true`.
- `queue-start` y `queue-resume` pueden publicar artículos según la configuración de BlogFlow. Requieren `confirmed: true` y la capacidad de publicación correspondiente.
- Las operaciones de escritura conservan la clave de idempotencia de 16 a 64 caracteres. Usa la misma clave al reintentar una operación.
- Las herramientas de Composer requieren Pro y los permisos de edición de la entrada. Generar imágenes exige permiso para subir medios. Aplicar un borrador admite una entrada nueva o una que ya esté en borrador.
- Las herramientas de Editorial exigen licencia válida. Para ejecutar sus flujos, activa Editorial y conserva el esquema al día. Los permisos de aprobación y cambios conservan sus propias concesiones.
- Los secretos de proveedores, OAuth, licencia, consentimientos y borrado se administran desde sus pantallas de WordPress. Las herramientas de configuración trabajan con campos permitidos y conservan el resto.

## Herramientas añadidas

| ID REST | Parámetros | Uso |
|---|---|---|
| `composer-snapshot` | `post_id` | Lee la sesión de un artículo editable. |
| `composer-save-snapshot` | `post_id`, `snapshot` con campos de título, controles, HTML o SEO | Aplica un parche a la sesión sin tocar el contenido publicado. |
| `composer-generate` | `title` y opcionalmente `post_id`, `post_language`, `post_length_variant`, `blog_prompt_profile`, `blog_prompt_custom_instructions`, `skip_images`, `include_faq`, `include_practical_examples`, `images_limit`, `internal_image_style` | Genera una previsualización de Composer. Omite imágenes por defecto. |
| `composer-regenerate-image` | `slot_type`, `prompt` y opcionalmente `post_id`, `slot_idx`, `title`, `section`, `internal_image_style` | Genera una imagen para el hueco seleccionado. Puede generar gasto. |
| `composer-apply-seo` | `post_id`, `confirmed` y campos opcionales de SEO, categoría principal e imagen destacada | Aplica cambios de Yoast al artículo. |
| `composer-apply-terms` | `post_id`, `confirmed`, listas opcionales de categorías o etiquetas e imagen destacada | Aplica taxonomías y medios con permisos de WordPress. |
| `composer-apply-draft` | `title`, `content_html`, `confirmed` y opcionalmente `post_id`, taxonomías, SEO, idioma y medios | Crea o actualiza un borrador. |
| `editorial-settings` | Ninguno | Lee la configuración editorial disponible y su estado. |
| `editorial-settings-update` | `settings`, `confirmed` | Modifica campos seleccionados de módulos, modo, presupuesto, inventario, calidad, plan, enlaces, investigación y routing. |
| `editorial-profile-update` | `revision`, `profile`, `confirmed` y opcionalmente `note` | Guarda una nueva revisión. Obtén la revisión actual con `editorial-memory`. |
| `editorial-facts` | `limit` y `offset` opcionales | Lista hechos pendientes o aprobados. |
| `editorial-fact-add` | `statement` y opcionalmente `source` | Crea un hecho pendiente de revisión. |
| `editorial-fact-review` | `id`, `status`, `confirmed` | Aprueba o rechaza un hecho manteniendo su registro. |
| `editorial-plan-add` | `title` y opcionalmente `angle`, `lang`, `cluster`, `profile`, `priority` | Añade un elemento al plan. |
| `editorial-plan-update` | `uuid`, `item` con los campos a modificar | Actualiza un elemento existente. |
| `editorial-plan-decide` | `uuid`, `status`, `confirmed` | Aprueba o programa un elemento del plan. |

En REST, `GET /wp-json/cbia/v1/tools` devuelve los esquemas JSON completos según los permisos de la cuenta. En Abilities el ID tiene prefijo `cbia/`. Royal MCP sustituye los guiones por guiones bajos y usa el prefijo `cbia_`. Las herramientas de escritura también requieren `idempotency_key`.
