/**
 * Admin venue form map. Moves the marker and the coordinate fields only.
 * Saving the form is what writes the venue.
 */
(function () {
    var mapEl = document.getElementById('aicc-venue-admin-map');
    var latEl = document.getElementById('id_latitude');
    var lngEl = document.getElementById('id_longitude');
    var unavailable = document.getElementById('aicc-venue-admin-map-unavailable');
    if (!mapEl || !latEl || !lngEl) {
        return;
    }

    var pending = null;
    var map = null;
    var marker = null;
    var ready = false;
    var reduceMotion = false;
    try {
        reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch (ignore) {
        reduceMotion = false;
    }

    function showUnavailable() {
        if (unavailable) {
            unavailable.hidden = false;
        }
    }

    function readPair() {
        var lat = parseFloat(latEl.value);
        var lng = parseFloat(lngEl.value);
        if (!isFinite(lat) || !isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
            return null;
        }
        return {lat: lat, lng: lng};
    }

    function place(lat, lng, animate) {
        if (!map) {
            pending = {latitude: lat, longitude: lng, animate: animate};
            return;
        }
        var ll = [lng, lat];
        if (!marker) {
            marker = new maplibregl.Marker({draggable: true, color: '#005f7e'})
                .setLngLat(ll)
                .addTo(map);
            marker.on('dragend', function () {
                var point = marker.getLngLat();
                latEl.value = Number(point.lat).toFixed(6);
                lngEl.value = Number(point.lng).toFixed(6);
            });
        } else {
            marker.setLngLat(ll);
        }
        var camera = {center: ll, zoom: Math.max(map.getZoom() || 0, 15)};
        if (animate && !reduceMotion && typeof map.flyTo === 'function') {
            map.flyTo(camera);
        } else {
            map.jumpTo(camera);
        }
    }

    function onFields() {
        var pair = readPair();
        if (pair) {
            place(pair.lat, pair.lng, false);
        }
    }

    latEl.addEventListener('change', onFields);
    lngEl.addEventListener('change', onFields);
    latEl.addEventListener('input', onFields);
    lngEl.addEventListener('input', onFields);

    window.addEventListener('aicc-venue-geocoded', function (event) {
        var detail = event && event.detail ? event.detail : null;
        if (!detail || typeof detail.latitude !== 'number' || typeof detail.longitude !== 'number') {
            return;
        }
        place(detail.latitude, detail.longitude, true);
    });

    if (typeof maplibregl === 'undefined' || typeof maplibregl.Map !== 'function') {
        showUnavailable();
        return;
    }
    if (maplibregl.supported && !maplibregl.supported()) {
        showUnavailable();
        return;
    }

    try {
        map = new maplibregl.Map({
            container: mapEl,
            style: 'https://tiles.openfreemap.org/styles/liberty',
            center: [121.0, 23.7],
            zoom: 5.6,
            attributionControl: false,
            cooperativeGestures: true,
            dragRotate: false,
            pitchWithRotate: false
        });
    } catch (ignore) {
        showUnavailable();
        return;
    }

    map.addControl(new maplibregl.AttributionControl({compact: false, customAttribution: 'OpenFreeMap'}));
    map.on('error', function () {
        if (!ready) {
            showUnavailable();
        }
    });
    map.on('load', function () {
        ready = true;
        if (pending) {
            place(pending.latitude, pending.longitude, !!pending.animate);
            pending = null;
            return;
        }
        var pair = readPair();
        if (pair) {
            place(pair.lat, pair.lng, false);
        }
    });
})();
