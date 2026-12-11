/**
 * Public venue directory map.
 *
 * Filters run in the browser. Tile requests go to the style host only:
 * no user id, no geocoding, no GPS, no nearby sort.
 */
(function () {
    'use strict';

    var STYLE_URL = 'https://tiles.openfreemap.org/styles/liberty';
    var NEUTRAL = {center: [20, 12], zoom: 0.6};
    var FIT_MAX_ZOOM = 12;
    var FIT_PADDING = 48;

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function text(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value);
    }

    function reducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function isDesktop() {
        if (window.matchMedia) {
            return window.matchMedia('(min-width: 901px)').matches;
        }
        return window.innerWidth >= 901;
    }

    function safeHttpUrl(value) {
        var url = text(value).replace(/^\s+|\s+$/g, '');
        if (!/^https?:\/\//i.test(url)) {
            return '';
        }
        if (/[\s<>"']/.test(url)) {
            return '';
        }
        return url;
    }

    function hasCoords(venue) {
        return venue
            && typeof venue.latitude === 'number'
            && typeof venue.longitude === 'number'
            && isFinite(venue.latitude)
            && isFinite(venue.longitude);
    }

    function featureId(venue) {
        // String ids stay clear of MapLibre's numeric cluster ids. A numeric
        // venue id can collide with a cluster and the clustered marker disappears.
        return 'venue-' + String(venue.id);
    }

    function appendLine(parent, className, value) {
        var line = text(value).replace(/^\s+|\s+$/g, '');
        if (!line) {
            return;
        }
        var node = document.createElement('p');
        node.className = className;
        node.textContent = line;
        parent.appendChild(node);
    }

    onReady(function () {
        var root = document.getElementById('aicc-venue-directory');
        var dataEl = document.getElementById('aicc-venue-directory-data');
        if (!root || !dataEl) {
            return;
        }

        var payload = {venues: [], countries: [], cities: [], levels: []};
        try {
            var parsed = JSON.parse(dataEl.textContent || '{}');
            if (parsed && typeof parsed === 'object') {
                payload.venues = parsed.venues || [];
                payload.countries = parsed.countries || [];
                payload.cities = parsed.cities || [];
                payload.levels = parsed.levels || [];
            }
        } catch (ignore) {
            payload = {venues: [], countries: [], cities: [], levels: []};
        }

        var venues = [];
        var byId = {};
        var i;
        for (i = 0; i < payload.venues.length; i++) {
            var row = payload.venues[i] || {};
            var venue = {
                id: row.id,
                name: text(row.name),
                code: text(row.code),
                level: text(row.level),
                levellabel: text(row.levellabel),
                country: text(row.country),
                city: text(row.city),
                address: text(row.address),
                latitude: typeof row.latitude === 'number' ? row.latitude : null,
                longitude: typeof row.longitude === 'number' ? row.longitude : null,
                website: safeHttpUrl(row.website),
                contact: text(row.contact)
            };
            if (!hasCoords(venue)) {
                venue.latitude = null;
                venue.longitude = null;
            }
            venues.push(venue);
            byId[String(venue.id)] = venue;
        }

        var searchEl = document.getElementById('aicc-venue-search');
        var countryEl = document.getElementById('aicc-venue-country');
        var cityEl = document.getElementById('aicc-venue-city');
        var levelEl = document.getElementById('aicc-venue-level');
        var clearEl = document.getElementById('aicc-venue-clear');
        var countEl = document.getElementById('aicc-venue-count');
        var listEl = document.getElementById('aicc-venue-list');
        var emptyEl = document.getElementById('aicc-venue-empty');
        var mapEl = document.getElementById('aicc-venue-map');
        var fitEl = document.getElementById('aicc-venue-fit');
        var showListEl = document.getElementById('aicc-venue-show-list');
        var showMapEl = document.getElementById('aicc-venue-show-map');
        var noCoordsText = root.getAttribute('data-no-coords') || '';
        var countTemplate = root.getAttribute('data-count-template') || '';
        var allLabel = '';
        if (countryEl && countryEl.options.length) {
            allLabel = countryEl.options[0].text;
        }

        var state = {
            query: '',
            country: '',
            city: '',
            level: '',
            selectedId: null,
            prevFeatureId: null,
            filtered: venues.slice(),
            map: null,
            popup: null,
            mapFailed: false,
            mapReady: false,
            faded: false,
            searchTimer: 0
        };

        function formatCount(count) {
            if (countTemplate.indexOf('@@COUNT@@') !== -1) {
                return countTemplate.replace('@@COUNT@@', String(count));
            }
            return countTemplate + ' ' + String(count);
        }

        function fillSelect(select, values, labelFor) {
            if (!select) {
                return;
            }
            var current = select.value;
            while (select.options.length) {
                select.remove(0);
            }
            var all = document.createElement('option');
            all.value = '';
            all.textContent = allLabel;
            select.appendChild(all);
            var seen = {};
            var n;
            for (n = 0; n < values.length; n++) {
                var value = text(values[n]);
                if (!value || seen[value]) {
                    continue;
                }
                seen[value] = true;
                var option = document.createElement('option');
                option.value = value;
                option.textContent = labelFor ? labelFor(value) : value;
                select.appendChild(option);
            }
            var found = false;
            for (n = 0; n < select.options.length; n++) {
                if (select.options[n].value === current) {
                    found = true;
                    break;
                }
            }
            select.value = found ? current : '';
        }

        function uniqueField(field, country) {
            var seen = {};
            var out = [];
            var n;
            for (n = 0; n < venues.length; n++) {
                if (country && venues[n].country !== country) {
                    continue;
                }
                var value = venues[n][field];
                if (!value || seen[value]) {
                    continue;
                }
                seen[value] = true;
                out.push(value);
            }
            return out;
        }

        function optionValues(provided, derived, restrict) {
            var source = (provided && provided.length) ? provided : derived;
            if (!restrict) {
                return source;
            }
            var allowed = {};
            var n;
            var out = [];
            var seen = {};
            for (n = 0; n < derived.length; n++) {
                allowed[derived[n]] = true;
            }
            for (n = 0; n < source.length; n++) {
                var value = text(source[n]);
                if (value && allowed[value] && !seen[value]) {
                    seen[value] = true;
                    out.push(value);
                }
            }
            for (n = 0; n < derived.length; n++) {
                if (derived[n] && !seen[derived[n]]) {
                    seen[derived[n]] = true;
                    out.push(derived[n]);
                }
            }
            return out;
        }

        function levelChoices() {
            if (payload.levels && payload.levels.length) {
                return payload.levels;
            }
            var derived = [];
            var seen = {};
            var n;
            for (n = 0; n < venues.length; n++) {
                var value = venues[n].levellabel || venues[n].level;
                if (!value || seen[value]) {
                    continue;
                }
                seen[value] = true;
                derived.push(value);
            }
            return derived;
        }

        function labelForLevel(code) {
            var n;
            for (n = 0; n < venues.length; n++) {
                if (venues[n].level === code && venues[n].levellabel) {
                    return venues[n].levellabel;
                }
            }
            return code;
        }

        function rebuildCities() {
            var country = countryEl ? countryEl.value : '';
            var derived = uniqueField('city', country);
            fillSelect(cityEl, optionValues(payload.cities, derived, true));
        }

        function readControls() {
            state.query = searchEl ? searchEl.value : '';
            state.country = countryEl ? countryEl.value : '';
            state.city = cityEl ? cityEl.value : '';
            state.level = levelEl ? levelEl.value : '';
        }

        function matches(venue) {
            if (state.country && venue.country !== state.country) {
                return false;
            }
            if (state.city && venue.city !== state.city) {
                return false;
            }
            if (state.level && venue.level !== state.level && venue.levellabel !== state.level) {
                return false;
            }
            var query = state.query.replace(/^\s+|\s+$/g, '').toLowerCase();
            if (!query) {
                return true;
            }
            var haystack = (venue.name + '\n' + venue.code + '\n' + venue.address).toLowerCase();
            return haystack.indexOf(query) !== -1;
        }

        function placeLine(venue) {
            if (venue.city && venue.country) {
                return venue.city + ' · ' + venue.country;
            }
            return venue.city || venue.country || '';
        }

        function levelText(venue) {
            return venue.levellabel || venue.level || '';
        }

        function buildPopup(venue) {
            var box = document.createElement('div');
            box.className = 'aicc-venue-popup';
            var name = document.createElement('p');
            name.className = 'aicc-venue-popup__name';
            name.textContent = venue.name;
            box.appendChild(name);
            appendLine(box, 'aicc-venue-popup__line', venue.code);
            appendLine(box, 'aicc-venue-popup__line', levelText(venue));
            appendLine(box, 'aicc-venue-popup__line', venue.address);
            appendLine(box, 'aicc-venue-popup__line', venue.contact);
            if (venue.website) {
                var link = document.createElement('a');
                link.className = 'aicc-venue-popup__web';
                link.href = venue.website;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = venue.website;
                box.appendChild(link);
            }
            return box;
        }

        function renderList() {
            if (!listEl) {
                return;
            }
            while (listEl.firstChild) {
                listEl.removeChild(listEl.firstChild);
            }
            var fragment = document.createDocumentFragment();
            var n;
            for (n = 0; n < state.filtered.length; n++) {
                fragment.appendChild(renderCard(state.filtered[n]));
            }
            listEl.appendChild(fragment);
            if (emptyEl) {
                emptyEl.hidden = state.filtered.length > 0;
            }
            if (countEl) {
                countEl.textContent = formatCount(state.filtered.length);
            }
        }

        function renderCard(venue) {
            var item = document.createElement('li');
            item.className = 'aicc-venue-card';
            item.setAttribute('data-id', String(venue.id));
            if (state.selectedId !== null && String(state.selectedId) === String(venue.id)) {
                item.classList.add('is-selected');
            }

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'aicc-venue-card__select';
            button.addEventListener('click', function () {
                selectVenue(venue.id, 'list');
            });

            var name = document.createElement('span');
            name.className = 'aicc-venue-card__name';
            name.textContent = venue.name;
            button.appendChild(name);

            var level = levelText(venue);
            if (venue.code || level) {
                var meta = document.createElement('span');
                meta.className = 'aicc-venue-card__meta';
                if (venue.code) {
                    var code = document.createElement('span');
                    code.className = 'aicc-venue-card__code';
                    code.textContent = venue.code;
                    meta.appendChild(code);
                }
                if (level) {
                    var pill = document.createElement('span');
                    pill.className = 'aicc-pill';
                    pill.textContent = level;
                    meta.appendChild(pill);
                }
                button.appendChild(meta);
            }

            var place = placeLine(venue);
            if (place) {
                var placeNode = document.createElement('span');
                placeNode.className = 'aicc-venue-card__line';
                placeNode.textContent = place;
                button.appendChild(placeNode);
            }
            if (venue.address) {
                var address = document.createElement('span');
                address.className = 'aicc-venue-card__line';
                address.textContent = venue.address;
                button.appendChild(address);
            }
            if (venue.contact) {
                var contact = document.createElement('span');
                contact.className = 'aicc-venue-card__line';
                contact.textContent = venue.contact;
                button.appendChild(contact);
            }
            if (!hasCoords(venue) && noCoordsText) {
                var note = document.createElement('span');
                note.className = 'aicc-venue-card__note';
                note.textContent = noCoordsText;
                button.appendChild(note);
            }
            item.appendChild(button);

            if (venue.website) {
                var link = document.createElement('a');
                link.className = 'aicc-venue-card__web';
                link.href = venue.website;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = venue.website;
                item.appendChild(link);
            }
            return item;
        }

        function markSelected() {
            if (!listEl) {
                return;
            }
            var cards = listEl.querySelectorAll('.aicc-venue-card');
            var n;
            for (n = 0; n < cards.length; n++) {
                var on = state.selectedId !== null && cards[n].getAttribute('data-id') === String(state.selectedId);
                if (on) {
                    cards[n].classList.add('is-selected');
                } else {
                    cards[n].classList.remove('is-selected');
                }
            }
        }

        function findCard(id) {
            if (!listEl) {
                return null;
            }
            var cards = listEl.querySelectorAll('.aicc-venue-card');
            var n;
            for (n = 0; n < cards.length; n++) {
                if (cards[n].getAttribute('data-id') === String(id)) {
                    return cards[n];
                }
            }
            return null;
        }

        function toGeoJSON(rows) {
            var features = [];
            var n;
            for (n = 0; n < rows.length; n++) {
                if (!hasCoords(rows[n])) {
                    continue;
                }
                features.push({
                    type: 'Feature',
                    id: featureId(rows[n]),
                    geometry: {
                        type: 'Point',
                        coordinates: [rows[n].longitude, rows[n].latitude]
                    },
                    properties: {
                        id: rows[n].id,
                        name: rows[n].name
                    }
                });
            }
            return {type: 'FeatureCollection', features: features};
        }

        function showNeutral(animate) {
            if (!state.map) {
                return;
            }
            if (!animate || reducedMotion()) {
                state.map.jumpTo(NEUTRAL);
            } else {
                state.map.easeTo(NEUTRAL);
            }
        }

        function fitTo(rows, animate) {
            if (!state.map || !state.mapReady) {
                return;
            }
            var coords = [];
            var n;
            for (n = 0; n < rows.length; n++) {
                if (hasCoords(rows[n])) {
                    coords.push([rows[n].longitude, rows[n].latitude]);
                }
            }
            if (!coords.length) {
                showNeutral(animate);
                return;
            }
            if (coords.length === 1) {
                var one = {center: coords[0], zoom: FIT_MAX_ZOOM};
                if (!animate || reducedMotion()) {
                    state.map.jumpTo(one);
                } else {
                    state.map.easeTo(one);
                }
                return;
            }
            var bounds = new maplibregl.LngLatBounds(coords[0], coords[0]);
            for (n = 1; n < coords.length; n++) {
                bounds.extend(coords[n]);
            }
            state.map.fitBounds(bounds, {
                padding: FIT_PADDING,
                maxZoom: FIT_MAX_ZOOM,
                duration: (!animate || reducedMotion()) ? 0 : 800
            });
        }

        function moveToVenue(venue) {
            if (!state.map || !hasCoords(venue)) {
                return;
            }
            var zoom = state.map.getZoom();
            if (zoom < 15) {
                zoom = 15;
            }
            var target = {
                center: [venue.longitude, venue.latitude],
                zoom: zoom
            };
            if (reducedMotion()) {
                state.map.jumpTo(target);
            } else {
                state.map.flyTo({
                    center: target.center,
                    zoom: target.zoom,
                    essential: false
                });
            }
        }

        function applyFeatureState() {
            if (!state.map || !state.mapReady || !state.map.getSource('venues')) {
                return;
            }
            var selected = state.selectedId !== null ? byId[String(state.selectedId)] : null;
            var nextFeatureId = (selected && hasCoords(selected)) ? featureId(selected) : null;
            if (state.prevFeatureId !== null && state.prevFeatureId !== nextFeatureId) {
                try {
                    state.map.removeFeatureState({source: 'venues', id: state.prevFeatureId});
                } catch (ignore) {
                    // Source may not have this id after a filter refresh.
                }
            }
            if (selected && hasCoords(selected)) {
                var id = featureId(selected);
                try {
                    state.map.setFeatureState({source: 'venues', id: id}, {selected: true});
                } catch (ignore) {
                    // Clustered features can reject state until the source settles.
                }
                state.prevFeatureId = id;
            } else {
                state.prevFeatureId = null;
            }
        }

        function openPopup(venue) {
            if (!state.map || !state.popup || !hasCoords(venue)) {
                return;
            }
            state.popup.setDOMContent(buildPopup(venue));
            state.popup.setLngLat([venue.longitude, venue.latitude]).addTo(state.map);
        }

        function closePopup() {
            if (state.popup) {
                state.popup.remove();
            }
        }

        function syncSource() {
            if (!state.map || !state.mapReady || !state.map.getSource('venues')) {
                return;
            }
            state.map.getSource('venues').setData(toGeoJSON(state.filtered));
            applyFeatureState();
        }

        function revealMarkers() {
            if (state.faded || !state.map) {
                return;
            }
            state.faded = true;
            if (reducedMotion()) {
                return;
            }
            window.setTimeout(function () {
                if (!state.map || state.mapFailed) {
                    return;
                }
                var layers = ['venue-clusters', 'venue-points'];
                var n;
                for (n = 0; n < layers.length; n++) {
                    if (state.map.getLayer(layers[n])) {
                        state.map.setPaintProperty(layers[n], 'circle-opacity', 1);
                    }
                }
                if (state.map.getLayer('venue-cluster-count')) {
                    state.map.setPaintProperty('venue-cluster-count', 'text-opacity', 1);
                }
            }, 60);
        }

        function addLayers() {
            if (!state.map || state.map.getSource('venues')) {
                return;
            }
            var opacity = (!state.faded && !reducedMotion()) ? 0 : 1;
            state.map.addSource('venues', {
                type: 'geojson',
                data: toGeoJSON(state.filtered),
                cluster: true,
                clusterMaxZoom: 14,
                clusterRadius: 48
            });
            state.map.addLayer({
                id: 'venue-clusters',
                type: 'circle',
                source: 'venues',
                filter: ['has', 'point_count'],
                paint: {
                    'circle-color': '#005f7e',
                    'circle-radius': ['step', ['get', 'point_count'], 16, 10, 20, 30, 26],
                    'circle-opacity': opacity,
                    'circle-stroke-width': 2,
                    'circle-stroke-color': '#ffffff'
                }
            });
            state.map.addLayer({
                id: 'venue-cluster-count',
                type: 'symbol',
                source: 'venues',
                filter: ['has', 'point_count'],
                layout: {
                    'text-field': ['get', 'point_count_abbreviated'],
                    'text-font': ['Noto Sans Bold'],
                    'text-size': 12
                },
                paint: {
                    'text-color': '#ffffff',
                    'text-opacity': opacity
                }
            });
            state.map.addLayer({
                id: 'venue-points',
                type: 'circle',
                source: 'venues',
                filter: ['!', ['has', 'point_count']],
                paint: {
                    'circle-color': [
                        'case',
                        ['boolean', ['feature-state', 'selected'], false],
                        '#005f7e',
                        '#74b42a'
                    ],
                    'circle-radius': [
                        'case',
                        ['boolean', ['feature-state', 'selected'], false],
                        9,
                        6
                    ],
                    'circle-stroke-width': 2,
                    'circle-stroke-color': [
                        'case',
                        ['boolean', ['feature-state', 'selected'], false],
                        '#74b42a',
                        '#005f7e'
                    ],
                    'circle-opacity': opacity
                }
            });

            state.map.on('click', 'venue-clusters', function (event) {
                var features = state.map.queryRenderedFeatures(event.point, {layers: ['venue-clusters']});
                if (!features.length) {
                    return;
                }
                var clusterId = Number(features[0].properties.cluster_id);
                var coordinates = features[0].geometry.coordinates;
                var source = state.map.getSource('venues');
                source.getClusterExpansionZoom(clusterId).then(function (zoom) {
                    if (!state.map || state.mapFailed) {
                        return;
                    }
                    var target = {center: coordinates, zoom: zoom};
                    if (reducedMotion()) {
                        state.map.jumpTo(target);
                    } else {
                        state.map.easeTo(target);
                    }
                }).catch(function () {
                    return null;
                });
            });

            state.map.on('click', 'venue-points', function (event) {
                if (!event.features || !event.features.length) {
                    return;
                }
                selectVenue(event.features[0].properties.id, 'map');
            });

            var hoverLayers = ['venue-clusters', 'venue-points'];
            var h;
            for (h = 0; h < hoverLayers.length; h++) {
                (function (layerId) {
                    state.map.on('mouseenter', layerId, function () {
                        state.map.getCanvas().style.cursor = 'pointer';
                    });
                    state.map.on('mouseleave', layerId, function () {
                        state.map.getCanvas().style.cursor = '';
                    });
                }(hoverLayers[h]));
            }
        }

        function showUnavailable() {
            if (state.mapFailed) {
                return;
            }
            state.mapFailed = true;
            root.classList.add('is-map-unavailable');
            if (state.map) {
                try {
                    state.map.remove();
                } catch (ignore) {
                    // The map node is already hidden.
                }
                state.map = null;
            }
        }

        function isStyleFailure(err) {
            if (!err) {
                return false;
            }
            var url = err.url ? String(err.url) : '';
            var message = err.message ? String(err.message) : '';
            if (url.indexOf('styles/liberty') !== -1) {
                return true;
            }
            return /style/i.test(message);
        }

        function ensureMap() {
            if (state.map || state.mapFailed || !mapEl) {
                if (state.map) {
                    state.map.resize();
                }
                return;
            }
            if (!window.maplibregl || typeof maplibregl.Map !== 'function') {
                showUnavailable();
                return;
            }
            if (typeof maplibregl.supported === 'function' && !maplibregl.supported()) {
                showUnavailable();
                return;
            }
            try {
                state.map = new maplibregl.Map({
                    container: mapEl,
                    style: STYLE_URL,
                    center: NEUTRAL.center,
                    zoom: NEUTRAL.zoom,
                    pitch: 0,
                    maxPitch: 0,
                    attributionControl: false,
                    fadeDuration: reducedMotion() ? 0 : 300
                });
            } catch (ignore) {
                showUnavailable();
                return;
            }

            if (state.map.dragRotate) {
                state.map.dragRotate.disable();
            }
            if (state.map.touchZoomRotate && state.map.touchZoomRotate.disableRotation) {
                state.map.touchZoomRotate.disableRotation();
            }
            if (state.map.keyboard && state.map.keyboard.disableRotation) {
                state.map.keyboard.disableRotation();
            }

            // Style attribution from the OpenFreeMap TileJSON. compact:false keeps the text visible.
            state.map.addControl(new maplibregl.AttributionControl({compact: false}));
            state.popup = new maplibregl.Popup({
                closeButton: true,
                closeOnClick: false,
                maxWidth: '280px',
                offset: 14
            });

            state.map.on('error', function (event) {
                if (state.mapReady || state.mapFailed) {
                    return;
                }
                var styleLoaded = false;
                try {
                    styleLoaded = state.map.isStyleLoaded();
                } catch (ignore) {
                    styleLoaded = false;
                }
                // A failed style fetch often has no "style" in the message.
                // Before the style is loaded, keep the list and show the fallback.
                if (isStyleFailure(event && event.error) || !styleLoaded) {
                    showUnavailable();
                }
            });

            state.map.on('load', function () {
                if (state.mapFailed) {
                    return;
                }
                state.mapReady = true;
                try {
                    addLayers();
                    syncSource();
                    fitTo(state.filtered, !reducedMotion());
                    revealMarkers();
                } catch (ignore) {
                    showUnavailable();
                }
            });
        }

        function selectVenue(id, origin) {
            var venue = byId[String(id)];
            if (!venue) {
                return;
            }
            var stillVisible = false;
            var n;
            for (n = 0; n < state.filtered.length; n++) {
                if (String(state.filtered[n].id) === String(venue.id)) {
                    stillVisible = true;
                    break;
                }
            }
            if (!stillVisible) {
                return;
            }
            state.selectedId = venue.id;
            markSelected();
            if (!hasCoords(venue)) {
                closePopup();
                applyFeatureState();
                return;
            }
            if (origin === 'list') {
                moveToVenue(venue);
            }
            openPopup(venue);
            applyFeatureState();
            if (origin === 'map') {
                var card = findCard(venue.id);
                if (card && card.scrollIntoView) {
                    card.scrollIntoView({
                        block: 'nearest',
                        behavior: reducedMotion() ? 'auto' : 'smooth'
                    });
                }
            }
        }

        function applyFilters() {
            readControls();
            var next = [];
            var n;
            for (n = 0; n < venues.length; n++) {
                if (matches(venues[n])) {
                    next.push(venues[n]);
                }
            }
            state.filtered = next;
            var selectedStill = false;
            if (state.selectedId !== null) {
                for (n = 0; n < next.length; n++) {
                    if (String(next[n].id) === String(state.selectedId)) {
                        selectedStill = true;
                        break;
                    }
                }
            }
            if (!selectedStill) {
                state.selectedId = null;
                closePopup();
            }
            renderList();
            if (state.mapReady) {
                syncSource();
                fitTo(state.filtered, !reducedMotion());
            }
        }

        function setPane(mapOn) {
            if (mapOn) {
                root.classList.add('is-show-map');
            } else {
                root.classList.remove('is-show-map');
            }
            if (showMapEl) {
                showMapEl.setAttribute('aria-pressed', mapOn ? 'true' : 'false');
                showMapEl.classList.toggle('is-active', mapOn);
            }
            if (showListEl) {
                showListEl.setAttribute('aria-pressed', mapOn ? 'false' : 'true');
                showListEl.classList.toggle('is-active', !mapOn);
            }
            if (mapOn || isDesktop()) {
                ensureMap();
            }
            var raf = window.requestAnimationFrame || function (fn) {
                return window.setTimeout(fn, 16);
            };
            raf(function () {
                if (state.map) {
                    state.map.resize();
                }
            });
        }

        fillSelect(countryEl, optionValues(payload.countries, uniqueField('country', ''), false));
        rebuildCities();
        fillSelect(levelEl, levelChoices(), labelForLevel);
        renderList();

        if (searchEl) {
            searchEl.addEventListener('input', function () {
                window.clearTimeout(state.searchTimer);
                state.searchTimer = window.setTimeout(applyFilters, 200);
            });
        }
        if (countryEl) {
            countryEl.addEventListener('change', function () {
                rebuildCities();
                applyFilters();
            });
        }
        if (cityEl) {
            cityEl.addEventListener('change', applyFilters);
        }
        if (levelEl) {
            levelEl.addEventListener('change', applyFilters);
        }
        if (clearEl) {
            clearEl.addEventListener('click', function () {
                window.clearTimeout(state.searchTimer);
                if (searchEl) {
                    searchEl.value = '';
                }
                if (countryEl) {
                    countryEl.value = '';
                }
                rebuildCities();
                if (cityEl) {
                    cityEl.value = '';
                }
                if (levelEl) {
                    levelEl.value = '';
                }
                applyFilters();
            });
        }
        if (fitEl) {
            fitEl.addEventListener('click', function () {
                fitTo(state.filtered, !reducedMotion());
            });
        }
        if (showListEl) {
            showListEl.addEventListener('click', function () {
                setPane(false);
            });
        }
        if (showMapEl) {
            showMapEl.addEventListener('click', function () {
                setPane(true);
            });
        }

        window.addEventListener('resize', function () {
            if (isDesktop()) {
                ensureMap();
            }
            if (state.map) {
                state.map.resize();
            }
        });

        if (isDesktop()) {
            ensureMap();
        }
    });
}());
