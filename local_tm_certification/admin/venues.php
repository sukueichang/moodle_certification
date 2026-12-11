<?php
/**
 * Venue maintenance.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/catalog_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\catalog_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/venues.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_venues', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_venues', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$deleteid = optional_param('deleteid', 0, PARAM_INT);
if ($deleteid > 0 && confirm_sesskey()) {
    catalog_manager::delete_venue($deleteid);
    redirect($PAGE->url, get_string('venue_saved', 'local_tm_certification'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

class local_tm_certification_venue_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'venuecode', get_string('venue_code', 'local_tm_certification'), ['size' => 20]);
        $mform->setType('venuecode', PARAM_ALPHANUMEXT);
        $mform->addRule('venuecode', null, 'required', null, 'client');

        $mform->addElement('text', 'name', get_string('venue_name', 'local_tm_certification'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement('select', 'certlevel', get_string('session_level', 'local_tm_certification'),
            session_manager::level_options());
        $mform->setType('certlevel', PARAM_ALPHANUMEXT);

        $mform->addElement('text', 'country', get_string('venue_country', 'local_tm_certification'), [
            'size' => 40,
            'maxlength' => 100,
        ]);
        $mform->setType('country', PARAM_TEXT);

        $mform->addElement('text', 'city', get_string('venue_city', 'local_tm_certification'), [
            'size' => 40,
            'maxlength' => 100,
        ]);
        $mform->setType('city', PARAM_TEXT);

        $mform->addElement('textarea', 'address', get_string('venue_address', 'local_tm_certification'), [
            'rows' => 3,
            'cols' => 60,
            'maxlength' => 500,
        ]);
        $mform->setType('address', PARAM_TEXT);

        $mform->addElement('text', 'mapurl', get_string('venue_mapurl_label', 'local_tm_certification'), [
            'size' => 60,
            'maxlength' => 2000,
        ]);
        $mform->setType('mapurl', PARAM_RAW_TRIMMED);
        $mform->addElement('button', 'mapurlapply', get_string('venue_mapurl_button', 'local_tm_certification'), [
            'type' => 'button',
        ]);
        $mform->addElement('static', 'mapurlhint', '', html_writer::div(
            get_string('venue_mapurl_hint', 'local_tm_certification'),
            'aicc-help'
        ));

        $mform->addElement('text', 'latitude', get_string('venue_latitude', 'local_tm_certification'), [
            'size' => 16,
            'maxlength' => 20,
        ]);
        $mform->setType('latitude', PARAM_RAW_TRIMMED);

        $mform->addElement('text', 'longitude', get_string('venue_longitude', 'local_tm_certification'), [
            'size' => 16,
            'maxlength' => 20,
        ]);
        $mform->setType('longitude', PARAM_RAW_TRIMMED);

        $mform->addElement('button', 'geocode', get_string('venue_geocode_button', 'local_tm_certification'), [
            'id' => 'venue-geocode-button',
            'type' => 'button',
        ]);
        $mform->addElement('static', 'geocodestatus', '', html_writer::div('', '', [
            'id' => 'venue-geocode-status',
            'aria-live' => 'polite',
        ]));
        $mform->addElement('static', 'geocodeattrib', '', html_writer::div(
            get_string('venue_geocode_attrib', 'local_tm_certification'),
            'aicc-help'
        ));

        $maphtml = html_writer::div('', 'aicc-venue-admin-map__canvas', ['id' => 'aicc-venue-admin-map']);
        $maphtml .= html_writer::div(get_string('venue_admin_map_hint', 'local_tm_certification'),
            'aicc-help aicc-venue-admin-map__hint');
        $maphtml .= html_writer::div(get_string('venue_admin_map_unavailable', 'local_tm_certification'),
            'aicc-help aicc-venue-admin-map__unavailable', [
                'id' => 'aicc-venue-admin-map-unavailable',
                'hidden' => 'hidden',
            ]);
        $mform->addElement('static', 'adminmap', get_string('venue_admin_map_label', 'local_tm_certification'), $maphtml);

        $mform->addElement('text', 'website', get_string('venue_website', 'local_tm_certification'), [
            'size' => 50,
            'maxlength' => 255,
        ]);
        $mform->setType('website', PARAM_RAW_TRIMMED);

        $mform->addElement('text', 'contact', get_string('venue_contact', 'local_tm_certification'), [
            'size' => 50,
            'maxlength' => 255,
        ]);
        $mform->setType('contact', PARAM_TEXT);

        $mform->addElement('date_selector', 'passedat', get_string('venue_passedat', 'local_tm_certification'), [
            'optional' => true,
        ]);

        $mform->addElement('advcheckbox', 'active', get_string('venue_active', 'local_tm_certification'));
        $mform->addElement('advcheckbox', 'listed', get_string('venue_listed', 'local_tm_certification'));
        $mform->setDefault('listed', 1);

        $this->add_action_buttons(false, get_string('venue_save', 'local_tm_certification'));
        $mform->addElement('static', 'editcancel', '', html_writer::link(
            new moodle_url('/local/tm_certification/admin/venues.php'),
            get_string('cancel')
        ));
    }
}

$editid = optional_param('id', 0, PARAM_INT);
$form = new local_tm_certification_venue_form();
if ($editid > 0) {
    $venue = catalog_manager::get_venue($editid);
    if ($venue) {
        $form->set_data($venue);
    }
} else {
    $form->set_data([
        'certlevel' => session_manager::LEVEL_BASIC,
        'active' => 1,
        'listed' => 1,
    ]);
}

if ($data = $form->get_data()) {
    try {
        catalog_manager::save_venue([
            'venuecode' => $data->venuecode,
            'name' => $data->name,
            'certlevel' => $data->certlevel,
            'passedat' => !empty($data->passedat) ? (int)$data->passedat : null,
            'active' => !empty($data->active),
            'country' => isset($data->country) ? $data->country : '',
            'city' => isset($data->city) ? $data->city : '',
            'address' => isset($data->address) ? $data->address : '',
            'latitude' => isset($data->latitude) ? $data->latitude : '',
            'longitude' => isset($data->longitude) ? $data->longitude : '',
            'listed' => !empty($data->listed) ? 1 : 0,
            'website' => isset($data->website) ? $data->website : '',
            'contact' => isset($data->contact) ? $data->contact : '',
        ], (int)$data->id);
        redirect($PAGE->url, get_string('venue_saved', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        \core\notification::error($e->getMessage());
    }
}

$venues = catalog_manager::get_venues(null, false);
$levels = session_manager::level_options();

$PAGE->requires->css(new moodle_url('/local/tm_certification/thirdparty/maplibre/maplibre-gl.css'));
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/venue_map.css'));

echo $OUTPUT->header();
echo dashboard_helper::open_shell(get_string('nav_venues', 'local_tm_certification'), '', 'venues');

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('venue_add', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
$form->display();
$geocodeurl = (new moodle_url('/local/tm_certification/admin/venue_geocode.php'))->out(false);
$geocodecfg = json_encode([
    'url' => $geocodeurl,
    'sesskey' => sesskey(),
    'ok' => get_string('venue_geocode_ok', 'local_tm_certification'),
    'fail' => get_string('venue_geocode_fail', 'local_tm_certification'),
    'busy' => get_string('venue_geocode_busy', 'local_tm_certification'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($geocodecfg === false) {
    $geocodecfg = '{}';
}
$geocodescript = <<<'JS'
(function() {
  var cfg = __CFG__;
  var btn = document.getElementById('venue-geocode-button');
  if (!btn) {
    btn = document.getElementById('id_geocode');
  }
  if (!btn || !cfg || !cfg.url) {
    return;
  }
  if (btn.getAttribute('data-geocode-bound') === '1') {
    return;
  }
  btn.setAttribute('data-geocode-bound', '1');
  btn.type = 'button';
  var inflight = false;
  btn.addEventListener('click', function(ev) {
    if (ev && ev.preventDefault) {
      ev.preventDefault();
    }
    if (inflight || btn.disabled) {
      return;
    }
    var status = document.getElementById('venue-geocode-status');
    var addressEl = document.getElementById('id_address');
    var cityEl = document.getElementById('id_city');
    var countryEl = document.getElementById('id_country');
    var latEl = document.getElementById('id_latitude');
    var lngEl = document.getElementById('id_longitude');
    var address = addressEl ? addressEl.value : '';
    var city = cityEl ? cityEl.value : '';
    var country = countryEl ? countryEl.value : '';
    if (!String(address).replace(/^\s+|\s+$/g, '')) {
      if (status) {
        status.textContent = cfg.fail;
      }
      return;
    }
    inflight = true;
    btn.disabled = true;
    if (status) {
      status.textContent = cfg.busy || '';
    }
    var xhr = new XMLHttpRequest();
    function finish() {
      inflight = false;
      btn.disabled = false;
    }
    xhr.open('POST', cfg.url, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    xhr.onload = function() {
      finish();
      var data = null;
      try {
        data = JSON.parse(xhr.responseText);
      } catch (e) {
        data = null;
      }
      if (data && data.ok === true && latEl && lngEl
          && typeof data.latitude === 'number' && typeof data.longitude === 'number') {
        latEl.value = String(data.latitude);
        lngEl.value = String(data.longitude);
        if (status) {
          status.textContent = cfg.ok;
        }
        try {
          window.dispatchEvent(new CustomEvent('aicc-venue-geocoded', {
            detail: {latitude: data.latitude, longitude: data.longitude}
          }));
        } catch (ignore) {
          latEl.dispatchEvent(new Event('change'));
        }
      } else if (status) {
        status.textContent = (data && data.busy) ? (cfg.busy || cfg.fail) : cfg.fail;
      }
    };
    xhr.onerror = function() {
      finish();
      if (status) {
        status.textContent = cfg.fail;
      }
    };
    xhr.send('sesskey=' + encodeURIComponent(cfg.sesskey)
      + '&address=' + encodeURIComponent(address)
      + '&city=' + encodeURIComponent(city)
      + '&country=' + encodeURIComponent(country));
  });
})();
JS;
$geocodescript = str_replace('__CFG__', $geocodecfg, $geocodescript);
echo html_writer::script($geocodescript);
$mapurl = (new moodle_url('/local/tm_certification/admin/venue_mapurl.php'))->out(false);
$mapurlcfg = json_encode([
    'url' => $mapurl,
    'sesskey' => sesskey(),
    'place' => get_string('venue_mapurl_ok', 'local_tm_certification'),
    'center' => get_string('venue_mapurl_center', 'local_tm_certification'),
    'fail' => get_string('venue_mapurl_fail', 'local_tm_certification'),
    'offline' => get_string('venue_mapurl_offline', 'local_tm_certification'),
    'rejected' => get_string('venue_mapurl_rejected', 'local_tm_certification'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($mapurlcfg === false) {
    $mapurlcfg = '{}';
}
$mapurlscript = <<<'JS'
(function() {
  var cfg = __MAPCFG__;
  var btn = document.querySelector('button[name="mapurlapply"]');
  var input = document.getElementById('id_mapurl');
  var latEl = document.getElementById('id_latitude');
  var lngEl = document.getElementById('id_longitude');
  var status = document.getElementById('venue-geocode-status');
  if (!btn || !input || !latEl || !lngEl || !cfg || !cfg.url) {
    return;
  }
  if (btn.getAttribute('data-mapurl-bound') === '1') {
    return;
  }
  btn.setAttribute('data-mapurl-bound', '1');
  btn.type = 'button';
  btn.addEventListener('click', function(ev) {
    if (ev && ev.preventDefault) {
      ev.preventDefault();
    }
    var link = (input.value || '').trim();
    if (!link) {
      if (status) {
        status.textContent = cfg.fail;
      }
      return;
    }
    btn.disabled = true;
    var body = 'sesskey=' + encodeURIComponent(cfg.sesskey) + '&url=' + encodeURIComponent(link);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', cfg.url, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    xhr.onload = function() {
      btn.disabled = false;
      var data = null;
      try {
        data = JSON.parse(xhr.responseText);
      } catch (e) {
        data = null;
      }
      if (!data || data.ok !== true || typeof data.latitude !== 'number' || typeof data.longitude !== 'number') {
        var reason = data && data.reason ? data.reason : 'nocoords';
        if (status) {
          if (reason === 'offline') {
            status.textContent = cfg.offline;
          } else if (reason === 'rejected') {
            status.textContent = cfg.rejected;
          } else {
            status.textContent = cfg.fail;
          }
        }
        return;
      }
      latEl.value = String(data.latitude);
      lngEl.value = String(data.longitude);
      if (status) {
        status.textContent = data.precision === 'center' ? cfg.center : cfg.place;
      }
      try {
        window.dispatchEvent(new CustomEvent('aicc-venue-geocoded', {
          detail: {latitude: data.latitude, longitude: data.longitude}
        }));
      } catch (ignore) {
        latEl.dispatchEvent(new Event('change'));
      }
    };
    xhr.onerror = function() {
      btn.disabled = false;
      if (status) {
        status.textContent = cfg.offline;
      }
    };
    xhr.send(body);
  });
})();
JS;
$mapurlscript = str_replace('__MAPCFG__', $mapurlcfg, $mapurlscript);
echo html_writer::script($mapurlscript);
$maplibreurl = (new moodle_url('/local/tm_certification/thirdparty/maplibre/maplibre-gl.js'))->out(false);
$adminmapurl = (new moodle_url('/local/tm_certification/javascript/venue_admin_map.js'))->out(false);
$loader = '(function () {' . "\n"
    . 'var src = ' . json_encode($maplibreurl) . ';' . "\n"
    . 'var had = (typeof window.define === "function");' . "\n"
    . 'var savedDefine = had ? window.define : undefined;' . "\n"
    . 'var savedAmd;' . "\n"
    . 'var cleared = false;' . "\n"
    . 'var replaced = false;' . "\n"
    . 'if (had) {' . "\n"
    . 'savedAmd = window.define.amd;' . "\n"
    . 'try { window.define.amd = undefined; cleared = (window.define.amd === undefined); } catch (ignore) { cleared = false; }' . "\n"
    . 'if (!cleared) { window.define = undefined; replaced = true; }' . "\n"
    . '}' . "\n"
    . 'try {' . "\n"
    . 'document.write("<script src=\\"" + String(src).replace(/"/g, "") + "\\"><\\/script>");' . "\n"
    . '} finally {' . "\n"
    . 'if (cleared) { window.define.amd = savedAmd; }' . "\n"
    . 'if (replaced) { window.define = savedDefine; }' . "\n"
    . '}' . "\n"
    . '})();';
echo html_writer::script($loader);
echo html_writer::script('', $adminmapurl);
echo html_writer::end_div();

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('nav_venues', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
$table = new html_table();
$table->head = [
    get_string('venue_code', 'local_tm_certification'),
    get_string('venue_name', 'local_tm_certification'),
    get_string('session_level', 'local_tm_certification'),
    get_string('venue_city', 'local_tm_certification'),
    get_string('venue_country', 'local_tm_certification'),
    get_string('venue_listed', 'local_tm_certification'),
    get_string('venue_website', 'local_tm_certification'),
    get_string('venue_passedat', 'local_tm_certification'),
    get_string('status'),
    get_string('actions'),
];
$table->data = [];
foreach ($venues as $v) {
    $city = isset($v->city) ? trim((string)$v->city) : '';
    $country = isset($v->country) ? trim((string)$v->country) : '';
    $websiteurl = catalog_manager::public_website(isset($v->website) ? $v->website : '');
    $websitecell = '-';
    if ($websiteurl !== '') {
        try {
            $websitecell = html_writer::link(new moodle_url($websiteurl), s($websiteurl), [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
            ]);
        } catch (Exception $e) {
            $websitecell = '-';
        }
    }
    $listedcell = '-';
    if (isset($v->listed)) {
        $listedcell = ((int)$v->listed === 1) ? get_string('yes') : get_string('no');
    }
    $table->data[] = [
        s((string)$v->venuecode),
        s($v->name),
        s($levels[$v->certlevel] ?? $v->certlevel),
        $city !== '' ? s($city) : '-',
        $country !== '' ? s($country) : '-',
        $listedcell,
        $websitecell,
        !empty($v->passedat) ? userdate((int)$v->passedat, get_string('strftimedate', 'langconfig')) : '-',
        (int)$v->active ? get_string('yes') : get_string('no'),
        html_writer::link(new moodle_url($PAGE->url, ['id' => $v->id]), get_string('edit'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']) . ' '
            . html_writer::link(new moodle_url($PAGE->url, ['deleteid' => $v->id, 'sesskey' => sesskey()]),
                get_string('delete'), ['class' => 'aicc-btn aicc-btn--warn aicc-btn--sm']),
    ];
}
if (empty($table->data)) {
    echo dashboard_helper::render_empty_state(get_string('venue_empty', 'local_tm_certification'));
} else {
    echo dashboard_helper::render_data_table($table);
}
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
