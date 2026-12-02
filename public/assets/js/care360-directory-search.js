/* Directory discovery: no third-party map or geocoding calls. */
(function () {
    'use strict';
    const form = document.getElementById('searchForm');
    if (!form || !form.dataset.directory) return;
    const results = document.querySelector('.' + form.dataset.directory);
    const more = document.getElementById('more-doctor');
    const filter = document.getElementById('filter_form');
    const location = document.getElementById('directory-location');
    const clear = document.getElementById('directory-clear-location');
    const locationStatus = document.getElementById('directory-location-status');
    const status = document.getElementById('directory-search-status');
    const lat = form.elements.namedItem(form.dataset.lat);
    const lng = form.elements.namedItem(form.dataset.lng);
    let page = 1, request = null, generation = 0, locationGeneration = 0, activeData = null;
    function data() {
        const payload = $(form).serializeArray();
        if (filter) {
            $(filter).find('input[name=select_specialist]:checked').each(function () {
                payload.push({name:'category[]',value:this.value});
            });
            $(filter).find('input[name=gender_type]:checked, select[name=sort_by]').each(function () {
                payload.push({name:this.name,value:this.value});
            });
        }
        return payload;
    }
    function search(append) {
        if (append && (request || more.hidden)) return;
        const ticket = ++generation;
        if (request) request.abort();
        const next = append ? page + 1 : 1;
        const payload = append && activeData ? activeData : data();
        status.textContent = form.dataset.loading;
        results.setAttribute('aria-busy','true');
        more.disabled = true;
        request = $.ajax({
            url:form.action, method:'POST', data:payload.concat([{name:'page',value:next}]),
            headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
            timeout:15000
        }).done(function (response) {
            if (ticket !== generation) return;
            if (!response || typeof response.html !== 'string' || !response.meta) {
                status.textContent = form.dataset.error; return;
            }
            if (append) $(results).append(response.html); else $(results).html(response.html);
            page = next; activeData = payload;
            more.hidden = Number(response.meta.current_page) >= Number(response.meta.last_page);
            status.textContent = '';
        }).fail(function (_, reason) {
            if (ticket === generation && reason !== 'abort') status.textContent = form.dataset.error;
        }).always(function () {
            if (ticket === generation) {
                request = null; more.disabled = false; results.removeAttribute('aria-busy');
            }
        });
    }
    form.addEventListener('submit', function (e) {e.preventDefault(); search(false);});
    if (filter) filter.addEventListener('change', function () {search(false);});
    more.addEventListener('click', function () {search(true);});
    clear.addEventListener('click', function () {
        ++locationGeneration; lat.value = ''; lng.value = ''; location.disabled = false;
        locationStatus.textContent = form.dataset.locationCleared;
    });
    location.addEventListener('click', function () {
        const ticket = ++locationGeneration;
        lat.value = ''; lng.value = '';
        if (!navigator.geolocation || !window.isSecureContext) {
            locationStatus.textContent = form.dataset.locationError; return;
        }
        location.disabled = true;
        navigator.geolocation.getCurrentPosition(function (position) {
            if (ticket !== locationGeneration) return;
            location.disabled = false;
            const a = position.coords.latitude, b = position.coords.longitude;
            if (!Number.isFinite(a) || !Number.isFinite(b) || Math.abs(a)>90 || Math.abs(b)>180) {
                locationStatus.textContent = form.dataset.locationError; return;
            }
            lat.value = a; lng.value = b;
            locationStatus.textContent = form.dataset.locationReady;
        }, function () {
            if (ticket !== locationGeneration) return;
            location.disabled = false; locationStatus.textContent = form.dataset.locationError;
        }, {enableHighAccuracy:false,timeout:10000,maximumAge:0});
    });
})();
