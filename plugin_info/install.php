<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function khgev_install() {
    if (config::byKey('port_server', 'khgev', '') === '') {
        config::save('port_server', '8095', 'khgev');
    }
    if (config::byKey('region', 'khgev', '') === '') {
        config::save('region', 'EU', 'khgev');
    }
    if (config::byKey('brand', 'khgev', '') === '') {
        config::save('brand', 'kia', 'khgev');
    }
    if (config::byKey('language', 'khgev', '') === '') {
        config::save('language', 'fr', 'khgev');
    }
    if (config::byKey('force_daily_limit', 'khgev', '') === '') {
        config::save('force_daily_limit', '10', 'khgev');
    }
    if (config::byKey('apikey', 'khgev', '', true) === '') {
        config::save('apikey', config::genKey(48), 'khgev');
    }
}

function khgev_update() {
    khgev_install();
}

function khgev_remove() {
    if (class_exists('khgev')) {
        khgev::deamon_stop();
    }
    @unlink('/tmp/jeedom/khgev/cci_bundle.json');
    @unlink('/tmp/jeedom/khgev/daemon_cfg.json');
}
