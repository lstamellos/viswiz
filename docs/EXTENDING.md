# Extending VisWiz

VisWiz exposes a small set of WordPress filters and a JavaScript API. They are
stable from the release that introduces them; anything not listed here is
internal and may change.

## PHP filters

### `viswiz_renderers`

Add a renderer. Return the array with your entries added; built-in renderers
cannot be removed or redefined, and entries without at least one known schema
(`categorical`, `time_series`, `xy`, `progress`, `geo`, `graph`, `diagram`) are
ignored.

```php
add_filter( 'viswiz_renderers', function ( array $renderers ): array {
    $renderers['heatmap'] = array(
        'label'    => __( 'Heat map', 'my-plugin' ),
        'schemas'  => array( 'categorical' ),
        'woo_live' => false,            // Only honoured for categorical renderers.
        'settings' => array( 'cell_size' ), // Common settings (title, colors, full screen) are added for you.
    );
    return $renderers;
} );
```

The renderer then appears in the visualization editor. It also needs a frontend
implementation (see `registerRenderer` below).

### `viswiz_sanitize_settings`

Settings are sanitized against a fixed list, so unknown keys are dropped. Read
your own keys from `$raw` and sanitize them; core keys always keep their
sanitized values.

```php
add_filter( 'viswiz_sanitize_settings', function ( array $clean, array $raw, string $renderer ): array {
    if ( 'heatmap' === $renderer ) {
        $clean['cell_size'] = max( 4, min( 64, absint( $raw['cell_size'] ?? 16 ) ) );
    }
    return $clean;
}, 10, 3 );
```

### `viswiz_public_payload`

Filter the JSON sent to the browser for saved visualizations and editor
previews. It is **public**: never add anything a visitor should not see.

```php
add_filter( 'viswiz_public_payload', function ( array $payload, array $config ): array {
    $payload['meta']['source_note'] = __( 'Source: annual report', 'my-plugin' );
    return $payload;
}, 10, 2 );
```

### `viswiz_payload_etag_parts`

Saved payloads are cached and revalidated by an ETag built from the
visualization and its dataset revision. If your `viswiz_public_payload`
callback depends on anything else, add it here or visitors keep the cached
version.

```php
add_filter( 'viswiz_payload_etag_parts', function ( array $parts, int $post_id ): array {
    $parts[] = get_option( 'my_plugin_source_note_version' );
    return $parts;
}, 10, 2 );
```

### `viswiz_visualization_html`

Filter the container markup printed by the block and the
`[viswiz_visualization]` shortcode. The result is printed as-is: escape
everything you add.

```php
add_filter( 'viswiz_visualization_html', function ( string $html, int $post_id ): string {
    return '<div class="my-chart-frame">' . $html . '</div>';
}, 10, 2 );
```

## JavaScript

Enqueue your script with `viswiz-frontend` as a dependency so it runs before
visualizations load.

### `window.VisWiz.registerRenderer( key, fn )`

Draw a custom renderer. `fn( container, spec )` receives the emptied container
and the public payload (`spec.settings`, `spec.data.rows` or
`spec.data.nodes`/`relations`, `spec.meta`). Built-in keys cannot be replaced.

```js
window.VisWiz.registerRenderer('heatmap', (container, spec) => {
  const size = spec.settings.cell_size || 16;
  // ...build DOM or SVG inside container...
});
```

### `viswiz:rendered` event

Dispatched on the container (and bubbling) after every render, including
refreshes of WooCommerce live data. `event.detail.spec` is the payload.

```js
document.addEventListener('viswiz:rendered', (event) => {
  console.log('Rendered', event.detail.spec.id, 'in', event.target);
});
```
