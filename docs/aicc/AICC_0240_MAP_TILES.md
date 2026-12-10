# AICC 0.24.0 map tiles

Checked: 2026-12-10.

## Library

| Item | Value |
|---|---|
| Library | MapLibre GL JS 4.7.1 |
| License | 3-Clause BSD. The file also keeps the BSD-3-Clause notice for Mapbox GL JS 1.13 and earlier. |
| Runtime files | `local_tm_certification/thirdparty/maplibre/maplibre-gl.js`, `maplibre-gl.css`, `LICENSE` |
| CDN | JavaScript and CSS are served from the plugin. They are not loaded from a CDN. |

The vendored `maplibre-gl.js` header points at `https://github.com/maplibre/maplibre-gl-js/blob/v4.7.1/LICENSE.txt` and the bundle version string is `4.7.1`.

## Tile source

| Item | Value |
|---|---|
| Style | `https://tiles.openfreemap.org/styles/liberty` (Liberty) |
| Vector TileJSON | `https://tiles.openfreemap.org/planet` |
| Attribution text | `OpenFreeMap © OpenMapTiles Data from OpenStreetMap` |
| Geocoding | Not called from this page. Coordinates come only from the venue directory payload. |

The Liberty style document does not contain its own `attribution` field. Its `openmaptiles` source points at the TileJSON above. Checked on 2026-12-10, that TileJSON `attribution` value is `OpenFreeMap © OpenMapTiles Data from OpenStreetMap` (with surrounding spaces as published).

MapLibre’s attribution control is enabled with `compact: false`, so the text stays visible instead of collapsing behind an info button. The control is not removed, and page CSS does not hide `.maplibregl-ctrl-attrib`.

The same style also requests a Natural Earth shaded-relief raster, sprites, and glyphs from `tiles.openfreemap.org`. Those requests are map tiles and style assets only.

## Terms

Sources read on 2026-12-10:

- https://openfreemap.org/
- https://openfreemap.org/quick_start/ (documents the Liberty style URL)
- https://openfreemap.org/tos/ (Terms of Service, last updated November 24, 2026)
- https://tiles.openfreemap.org/styles/liberty
- https://tiles.openfreemap.org/planet

What those pages say:

- The public instance is free. There is no registration, no API key, and no stated cap on map views.
- Commercial use is allowed.
- Attribution is required. OpenFreeMap says MapLibre adds it automatically. The required text is OpenFreeMap, © OpenMapTiles, and data from OpenStreetMap. The OpenFreeMap name is described as appreciated rather than mandatory; this page still shows whatever attribution the style’s TileJSON supplies, including OpenFreeMap.
- The service is provided as-is and may be discontinued without notice. Delivery may go through Cloudflare.
- Offline area downloads are limited (3,000 tiles, 50 MB, 4 parallel requests, and an app User-Agent). This page does not download offline packs. It only requests tiles for the current view.

## Conclusion

The Liberty style does not require a paid key, and the published terms allow this public venue directory to use the public instance. Attribution must remain visible. The page does not send user identifiers or other personal data on tile requests, and it does not call a geocoder.

The remaining uncertainty is availability, not permission: the terms allow the public instance to stop or change without notice. If that happens, the directory list still renders and the map area shows the existing “map unavailable” message.
