# Conectividad con IA R1.2

En WordPress, abre **CBIAStudio BlogFlow ? Conectividad con IA**. Elige el conector, concede herramientas al usuario de WordPress y guarda. Cada conector empieza desactivado en una instalaci?n nueva. Los permisos de escritura, publicaci?n y operaciones con coste tienen controles separados. Al actualizar, se conservan las concesiones por usuario y los controles de lectura y escritura de R1.1. Los controles nuevos se activan expresamente.

## Conectar Royal MCP en MB Investigaciones

1. En el plugin Royal MCP, activa su servidor y copia la URL HTTPS que muestra el panel de conexiones. En una instalaci?n est?ndar, la ruta termina en `/wp-json/royal-mcp/v1/mcp`.
2. En BlogFlow, activa Royal MCP. Selecciona el usuario que se autorizar? en el cliente, aplica el perfil **Solo lectura** y guarda. **Comprobar la conexi?n guardada** verifica el estado local.
3. En ChatGPT web, abre **Plugins**, a?ade un servidor MCP personalizado y pega la URL. Selecciona OAuth si Royal MCP lo anuncia para tu configuraci?n y autoriza la misma cuenta de WordPress. Instala el plugin en el espacio que permite MCP y abre una conversaci?n con ?l.
4. Pide al cliente que ejecute `cbia_diagnostics`. Comprueba la operaci?n en **Actividad y auditor?a** de BlogFlow. A?ade herramientas de escritura cuando est?s listo y guarda el cambio. La cuenta sigue sujeta a sus roles y permisos de edici?n de WordPress.

[Gu?a oficial de Royal MCP](https://royalplugins.com/support/royal-mcp/) ? [Servidores MCP personalizados en ChatGPT](https://developers.openai.com/api/docs/guides/custom-mcp-server)

## Nombres y autorizaci?n

- REST usa la ruta `/wp-json/cbia/v1/tools`. Haz descubrimiento con GET y ejecuta mediante POST a `/wp-json/cbia/v1/tools/<herramienta>` con JSON y autenticaci?n de WordPress.
- WordPress MCP Adapter usa nombres `cbia/<herramienta>` en el servidor predeterminado. Requiere WordPress Abilities API y MCP Adapter.
- Royal MCP usa `cbia_<herramienta>` con guiones convertidos en guiones bajos.
- Todas las escrituras aceptan una clave de idempotencia obligatoria. Reutil?zala al reintentar. Los permisos de WordPress, por entrada y por herramienta se aplican adem?s del conector.
- El enlace ?Comprobar la conexi?n? verifica requisitos locales. Un cliente ha llegado a BlogFlow cuando hay operaciones registradas en auditor?a. El registro no representa una sesi?n en vivo.

## Enlazado de Editorial

`editorial-links` devuelve una vista previa local de formato `text`, `card` o `auto`. `editorial-link-propose` guarda propuestas y devuelve sus identificadores. Consulta `editorial-link-detail` antes de enviar los ?ndices seleccionados a `editorial-link-apply`, con `confirmed: true`. Usa `editorial-link-discard` para descartar propuestas y `editorial-link-undo` para retirar un enlace o tarjeta concreta. La retirada conserva las dem?s ediciones y devuelve conflicto si el elemento cambi? o su identificaci?n es ambigua.

## Cat?logo y esquemas

Los identificadores y par?metros son los que acepta el cat?logo nativo. Las operaciones pueden faltar del descubrimiento seg?n licencia, m?dulos activos, permisos y conector.

### Diagn?stico

<details><summary><code>diagnostics</code> ? Base y Pro ? Lectura</summary>

Report edition and connector status.

Capacidad de WordPress `read`.

```json
{
  "type": "object",
  "properties": {},
  "required": [],
  "additionalProperties": false
}
```

</details>

### Art?culos

<details><summary><code>post-find</code> ? Base y Pro ? Lectura</summary>

Search WordPress posts by title and status. Results contain only posts you can edit.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "query": {
      "type": "string",
      "minLength": 1,
      "maxLength": 160,
      "description": ""
    },
    "status": {
      "type": "string",
      "enum": [
        "draft",
        "pending",
        "publish",
        "future",
        "private"
      ],
      "default": "draft"
    },
    "page": {
      "type": "integer",
      "minimum": 1,
      "maximum": 100,
      "default": 1
    }
  },
  "required": [],
  "additionalProperties": false
}
```

</details>

<details><summary><code>post-read</code> ? Base y Pro ? Lectura</summary>

Read the current post content, status and revision for editing.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    }
  },
  "required": [
    "post_id"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>post-update</code> ? Base y Pro ? Escritura, Publicaci?n seg?n la acci?n</summary>

Apply selected content fields to a post you can edit. Include the current revision and confirm the update.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    },
    "confirmed": {
      "type": "boolean",
      "enum": [
        true
      ]
    },
    "revision": {
      "type": "string",
      "pattern": "^[a-f0-9]{64}$",
      "maxLength": 64
    },
    "title": {
      "type": "string",
      "minLength": 1,
      "maxLength": 250,
      "description": ""
    },
    "html": {
      "type": "string",
      "maxLength": 50000
    },
    "excerpt": {
      "type": "string",
      "maxLength": 1000
    },
    "post_status": {
      "type": "string",
      "enum": [
        "publish",
        "future"
      ]
    },
    "post_date_local": {
      "type": "string",
      "maxLength": 16,
      "pattern": "^(?:\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2})?$",
      "description": "YYYY-MM-DDTHH:MM in the site time zone."
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "revision",
    "confirmed",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>title-parse-csv</code> ? Base y Pro ? Lectura</summary>

Parse the first column of inline CSV with an optional header.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "csv": {
      "type": "string",
      "minLength": 1,
      "maxLength": 20000,
      "description": ""
    }
  },
  "required": [
    "csv"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>title-check</code> ? Base y Pro ? Lectura</summary>

Check whether a title exists and resolve its current prompt profile.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "title": {
      "type": "string",
      "minLength": 1,
      "maxLength": 250,
      "description": ""
    }
  },
  "required": [
    "title"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>generation-preview</code> ? Base y Pro ? Escritura, Puede generar costes</summary>

Generate article HTML and SEO fields with a user-scoped token. May incur provider costs.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "title": {
      "type": "string",
      "minLength": 1,
      "maxLength": 250,
      "description": ""
    },
    "post_language": {
      "type": "string",
      "minLength": 1,
      "maxLength": 60,
      "description": ""
    },
    "post_length_variant": {
      "type": "string",
      "enum": [
        "short",
        "medium",
        "long"
      ]
    },
    "blog_prompt_profile": {
      "type": "string",
      "minLength": 1,
      "maxLength": 64,
      "description": "Profile key from prompt-profiles."
    },
    "blog_prompt_custom_instructions": {
      "type": "string",
      "minLength": 1,
      "maxLength": 6000,
      "description": ""
    },
    "include_faq": {
      "type": "boolean"
    },
    "include_practical_examples": {
      "type": "boolean"
    },
    "skip_images": {
      "type": "boolean",
      "default": true
    },
    "images_limit": {
      "type": "integer",
      "minimum": 1,
      "maximum": 4
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "title",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>preview-create-post</code> ? Base y Pro ? Escritura, Publicaci?n seg?n la acci?n</summary>

Consume a preview token and save a post. Defaults to draft.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "preview_token": {
      "type": "string",
      "minLength": 1,
      "maxLength": 128,
      "description": "Token returned by generation-preview for this user."
    },
    "title": {
      "type": "string",
      "minLength": 1,
      "maxLength": 250,
      "description": "Optional edited title."
    },
    "html": {
      "type": "string",
      "minLength": 1,
      "maxLength": 50000,
      "description": "Optional edited HTML."
    },
    "post_status": {
      "type": "string",
      "enum": [
        "draft",
        "publish",
        "future"
      ],
      "default": "draft"
    },
    "confirmed": {
      "type": "boolean",
      "default": false,
      "description": "Required when publishing or scheduling a post."
    },
    "post_date_local": {
      "type": "string",
      "maxLength": 16,
      "pattern": "^(?:\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2})?$",
      "description": "YYYY-MM-DDTHH:MM in the site time zone."
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "preview_token",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>preview-cancel</code> ? Base y Pro ? Escritura</summary>

Discard this user’s preview and its temporary media.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "preview_token": {
      "type": "string",
      "minLength": 1,
      "maxLength": 128,
      "description": "Token returned by generation-preview for this user."
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "preview_token",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-snapshot</code> ? Base y Pro ? Lectura</summary>

Read the saved Composer snapshot for an editable post.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807
    }
  },
  "required": [
    "post_id"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-save-snapshot</code> ? Base y Pro ? Escritura</summary>

Update supplied snapshot fields for an editable post. Keeps the post content and omitted snapshot fields.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807
    },
    "snapshot": {
      "type": "object",
      "properties": {
        "focus_keyphrase": {
          "type": "string",
          "maxLength": 250
        },
        "meta_description": {
          "type": "string",
          "maxLength": 350
        },
        "title": {
          "type": "string",
          "maxLength": 250
        },
        "final_html": {
          "type": "string",
          "maxLength": 50000
        },
        "preview_html": {
          "type": "string",
          "maxLength": 50000
        },
        "controls": {
          "type": "object",
          "properties": {
            "length": {
              "type": "string",
              "enum": [
                "short",
                "medium",
                "long"
              ]
            },
            "language": {
              "type": "string",
              "minLength": 1,
              "maxLength": 60,
              "description": ""
            },
            "internal_style": {
              "type": "string",
              "enum": [
                "banner",
                "normal"
              ]
            },
            "internal_images": {
              "type": "integer",
              "minimum": 0,
              "maximum": 3
            },
            "prompt_profile": {
              "type": "string",
              "minLength": 1,
              "maxLength": 64,
              "description": ""
            },
            "include_faq": {
              "type": "boolean"
            },
            "include_practical_examples": {
              "type": "boolean"
            }
          },
          "additionalProperties": false
        }
      },
      "additionalProperties": false
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "snapshot",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-generate</code> ? Base y Pro ? Escritura, Puede generar costes</summary>

Generate a Composer preview with optional images. An existing post ID is used for duplicate-title checks.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 0,
      "maximum": 9223372036854775807,
      "default": 0
    },
    "title": {
      "type": "string",
      "minLength": 1,
      "maxLength": 250,
      "description": ""
    },
    "post_language": {
      "type": "string",
      "minLength": 1,
      "maxLength": 60,
      "description": ""
    },
    "post_length_variant": {
      "type": "string",
      "enum": [
        "short",
        "medium",
        "long"
      ]
    },
    "blog_prompt_profile": {
      "type": "string",
      "minLength": 1,
      "maxLength": 64,
      "description": ""
    },
    "blog_prompt_custom_instructions": {
      "type": "string",
      "minLength": 1,
      "maxLength": 6000,
      "description": ""
    },
    "skip_images": {
      "type": "boolean",
      "default": true
    },
    "include_faq": {
      "type": "boolean",
      "default": false
    },
    "include_practical_examples": {
      "type": "boolean"
    },
    "images_limit": {
      "type": "integer",
      "minimum": 1,
      "maximum": 4
    },
    "internal_image_style": {
      "type": "string",
      "enum": [
        "banner",
        "normal"
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "title",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-apply-terms</code> ? Base y Pro ? Escritura</summary>

Set supplied taxonomies or featured image on an editable post after confirmation.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807
    },
    "category_ids": {
      "type": "array",
      "items": {
        "type": "integer",
        "minimum": 1,
        "maximum": 9223372036854775807
      },
      "minItems": 1,
      "maxItems": 25
    },
    "tag_ids": {
      "type": "array",
      "items": {
        "type": "integer",
        "minimum": 1,
        "maximum": 9223372036854775807
      },
      "minItems": 1,
      "maxItems": 25
    },
    "tag_names": {
      "type": "array",
      "items": {
        "type": "string",
        "minLength": 1,
        "maxLength": 120,
        "description": ""
      },
      "minItems": 1,
      "maxItems": 25
    },
    "featured_attach_id": {
      "type": "integer",
      "minimum": 0,
      "maximum": 9223372036854775807
    },
    "confirmed": {
      "type": "boolean",
      "enum": [
        true
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "confirmed",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-apply-draft</code> ? Base y Pro ? Escritura</summary>

Create a draft or update an existing draft with reviewed HTML and optional SEO, media and taxonomies.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 0,
      "maximum": 9223372036854775807,
      "default": 0
    },
    "category_ids": {
      "type": "array",
      "items": {
        "type": "integer",
        "minimum": 1,
        "maximum": 9223372036854775807
      },
      "minItems": 1,
      "maxItems": 25
    },
    "tag_ids": {
      "type": "array",
      "items": {
        "type": "integer",
        "minimum": 1,
        "maximum": 9223372036854775807
      },
      "minItems": 1,
      "maxItems": 25
    },
    "tag_names": {
      "type": "array",
      "items": {
        "type": "string",
        "minLength": 1,
        "maxLength": 120,
        "description": ""
      },
      "minItems": 1,
      "maxItems": 25
    },
    "focus_keyphrase": {
      "type": "string",
      "maxLength": 250
    },
    "meta_description": {
      "type": "string",
      "maxLength": 350
    },
    "featured_attach_id": {
      "type": "integer",
      "minimum": 0,
      "maximum": 9223372036854775807
    },
    "confirmed": {
      "type": "boolean",
      "enum": [
        true
      ]
    },
    "title": {
      "type": "string",
      "minLength": 1,
      "maxLength": 250,
      "description": ""
    },
    "content_html": {
      "type": "string",
      "minLength": 1,
      "maxLength": 50000,
      "description": ""
    },
    "post_language": {
      "type": "string",
      "maxLength": 60
    },
    "include_faq": {
      "type": "boolean"
    },
    "internal_image_style": {
      "type": "string",
      "enum": [
        "banner",
        "normal"
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "title",
    "content_html",
    "confirmed",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

### SEO

<details><summary><code>seo-preview</code> ? Base y Pro ? Lectura</summary>

Compute focus keyphrase and meta description locally.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    }
  },
  "required": [
    "post_id"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>seo-reindex</code> ? Base y Pro ? Escritura</summary>

Refresh Yoast’s index for one post.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-apply-seo</code> ? Base y Pro ? Escritura</summary>

Apply Yoast metadata and optional featured image to the identified post after confirmation.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807
    },
    "focus_keyphrase": {
      "type": "string",
      "maxLength": 250
    },
    "meta_description": {
      "type": "string",
      "maxLength": 350
    },
    "featured_attach_id": {
      "type": "integer",
      "minimum": 0,
      "maximum": 9223372036854775807
    },
    "confirmed": {
      "type": "boolean",
      "enum": [
        true
      ]
    },
    "seo_title": {
      "type": "string",
      "maxLength": 250
    },
    "og_title": {
      "type": "string",
      "maxLength": 250
    },
    "og_description": {
      "type": "string",
      "maxLength": 350
    },
    "tw_title": {
      "type": "string",
      "maxLength": 250
    },
    "tw_description": {
      "type": "string",
      "maxLength": 350
    },
    "primary_category": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "confirmed",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

### Im?genes

<details><summary><code>image-prompt-get</code> ? Base y Pro ? Lectura</summary>

Return a post image override and the configured template.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    },
    "type": {
      "type": "string",
      "enum": [
        "featured",
        "internal"
      ]
    },
    "index": {
      "type": "integer",
      "minimum": 1,
      "maximum": 4,
      "default": 1
    }
  },
  "required": [
    "post_id",
    "type"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>image-prompt-set</code> ? Base y Pro ? Escritura</summary>

Set or clear a specific post image override.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    },
    "type": {
      "type": "string",
      "enum": [
        "featured",
        "internal"
      ]
    },
    "index": {
      "type": "integer",
      "minimum": 1,
      "maximum": 4,
      "default": 1
    },
    "prompt": {
      "type": "string",
      "maxLength": 6000
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "type",
    "prompt",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>image-regenerate</code> ? Base y Pro ? Escritura, Puede generar costes</summary>

Replace an existing post image slot. May incur costs.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "maximum": 9223372036854775807,
      "description": "WordPress post ID."
    },
    "type": {
      "type": "string",
      "enum": [
        "featured",
        "internal"
      ]
    },
    "index": {
      "type": "integer",
      "minimum": 1,
      "maximum": 4,
      "default": 1
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "post_id",
    "type",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>composer-regenerate-image</code> ? Base y Pro ? Escritura, Puede generar costes</summary>

Generate a featured or internal slot image using a prompt. May incur provider charges.

Capacidad de WordPress `edit_posts`.

```json
{
  "type": "object",
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 0,
      "maximum": 9223372036854775807,
      "default": 0
    },
    "slot_type": {
      "type": "string",
      "enum": [
        "featured",
        "internal"
      ]
    },
    "slot_idx": {
      "type": "integer",
      "minimum": 0,
      "maximum": 3,
      "default": 0
    },
    "prompt": {
      "type": "string",
      "minLength": 1,
      "maxLength": 6000,
      "description": ""
    },
    "title": {
      "type": "string",
      "maxLength": 250
    },
    "section": {
      "type": "string",
      "enum": [
        "intro",
        "body",
        "faq",
        "conclusion"
      ]
    },
    "internal_image_style": {
      "type": "string",
      "enum": [
        "banner",
        "normal"
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "slot_type",
    "prompt",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

### Planificaci?n

<details><summary><code>queue-status</code> ? Base y Pro ? Lectura</summary>

Read checkpoint counts and the next generation event.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {},
  "required": [],
  "additionalProperties": false
}
```

</details>

<details><summary><code>queue-start</code> ? Base y Pro ? Escritura, Publicaci?n seg?n la acci?n, Puede generar costes</summary>

Start generation for explicit titles using the site’s Blog settings. May publish posts and incur costs.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "confirmed": {
      "type": "boolean",
      "enum": [
        true
      ]
    },
    "titles": {
      "type": "array",
      "items": {
        "type": "string",
        "minLength": 1,
        "maxLength": 250,
        "description": ""
      },
      "minItems": 1,
      "maxItems": 50
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "titles",
    "confirmed",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>queue-resume</code> ? Base y Pro ? Escritura, Publicaci?n seg?n la acci?n, Puede generar costes</summary>

Resume an existing checkpoint. May publish posts and incur costs.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "confirmed": {
      "type": "boolean",
      "enum": [
        true
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "confirmed",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>queue-stop</code> ? Base y Pro ? Escritura</summary>

Pause active runs and clear pending generation events. In-flight requests may finish.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>schedule-get</code> ? Base y Pro ? Lectura</summary>

Read scheduling and image-fill settings.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {},
  "required": [],
  "additionalProperties": false
}
```

</details>

<details><summary><code>schedule-set</code> ? Base y Pro ? Escritura, Puede generar costes</summary>

Set interval, first publication time and automatic pending image fill.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "interval_days": {
      "type": "integer",
      "minimum": 1,
      "maximum": 365
    },
    "first_local": {
      "type": "string",
      "maxLength": 16,
      "pattern": "^(?:\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2})?$",
      "description": "YYYY-MM-DDTHH:MM in the site time zone."
    },
    "image_fill": {
      "type": "boolean"
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "interval_days",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

### Proveedores y consumo

<details><summary><code>usage-summary</code> ? Base y Pro ? Lectura</summary>

Read aggregate provider usage. Detailed cost totals are available in Pro.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "days": {
      "type": "integer",
      "minimum": 1,
      "maximum": 90,
      "default": 30
    }
  },
  "required": [],
  "additionalProperties": false
}
```

</details>

<details><summary><code>provider-status</code> ? Base y Pro ? Lectura</summary>

Read configuration status and model IDs for one provider.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "provider": {
      "type": "string",
      "enum": [
        "openai",
        "google",
        "anthropic",
        "deepseek"
      ]
    }
  },
  "required": [
    "provider"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>provider-models</code> ? Base y Pro ? Lectura</summary>

Read up to 100 model IDs per capability from the local catalog.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "provider": {
      "type": "string",
      "enum": [
        "openai",
        "google",
        "anthropic",
        "deepseek"
      ]
    }
  },
  "required": [
    "provider"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>provider-select</code> ? Base y Pro ? Escritura</summary>

Set the active text or image provider using an ID from provider-models.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "provider": {
      "type": "string",
      "enum": [
        "openai",
        "google",
        "anthropic",
        "deepseek"
      ]
    },
    "model": {
      "type": "string",
      "minLength": 1,
      "maxLength": 160,
      "description": ""
    },
    "kind": {
      "type": "string",
      "enum": [
        "text",
        "image"
      ],
      "default": "text"
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "provider",
    "model",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>provider-test</code> ? Base y Pro ? Escritura, Puede generar costes</summary>

Test the saved provider connection and return its public state.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "provider": {
      "type": "string",
      "enum": [
        "openai",
        "google",
        "anthropic",
        "deepseek"
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "provider",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

<details><summary><code>provider-sync-models</code> ? Base y Pro ? Escritura</summary>

Refresh the model list from BlogFlow’s local catalog.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "provider": {
      "type": "string",
      "enum": [
        "openai",
        "google",
        "anthropic",
        "deepseek"
      ]
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "provider",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>

### Configuraci?n

<details><summary><code>prompt-profiles</code> ? Base y Pro ? Lectura</summary>

Return available profiles and the current prompt mode.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {},
  "required": [],
  "additionalProperties": false
}
```

</details>

<details><summary><code>prompt-settings</code> ? Base y Pro ? Escritura</summary>

Set the default profile and custom instructions. Empty instructions clear them.

Capacidad de WordPress `manage_options`.

```json
{
  "type": "object",
  "properties": {
    "profile": {
      "type": "string",
      "minLength": 1,
      "maxLength": 64,
      "description": "Profile key from prompt-profiles."
    },
    "instructions": {
      "type": "string",
      "maxLength": 6000
    },
    "idempotency_key": {
      "type": "string",
      "minLength": 16,
      "maxLength": 64,
      "pattern": "^[a-zA-Z0-9_-]{16,64}$",
      "description": "Unique key for this action. Reuse the same key on retries."
    }
  },
  "required": [
    "profile",
    "instructions",
    "idempotency_key"
  ],
  "additionalProperties": false
}
```

</details>
