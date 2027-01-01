<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

if (!isConnect('admin')) {
    include_file('desktop', '404', 'php');
    die();
}

$languages = ['fr', 'en', 'de', 'es', 'it', 'nl', 'pt', 'cs', 'da', 'fi', 'hu', 'no', 'pl', 'sk', 'sv'];
$hasCachedToken = file_exists('/tmp/jeedom/khgev/cci_bundle.json');
?>
<form class="form-horizontal">
    <fieldset>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Région}}</label>
            <div class="col-lg-2">
                <select class="configKey form-control" data-l1key="region">
                    <option value="EU">{{Europe}}</option>
                    <option value="US">{{USA}}</option>
                    <option value="CA">{{Canada}}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Marque}}</label>
            <div class="col-lg-2">
                <select class="configKey form-control" data-l1key="brand">
                    <option value="kia">{{Kia}}</option>
                    <option value="hyundai">{{Hyundai}}</option>
                    <option value="genesis">{{Genesis}}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Email du compte connecté}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="username" autocomplete="username" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Mot de passe}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="password" type="password" autocomplete="current-password" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Code PIN}}</label>
            <div class="col-lg-2">
                <input class="configKey form-control" data-l1key="pin" type="password" autocomplete="off" />
            </div>
        </div>
        <div class="form-group" id="khgev_eu_login">
            <label class="col-lg-4 control-label">{{Connexion compte (OneApp/CCI)}}</label>
            <div class="col-lg-6">
                <button type="button" class="btn btn-info" id="bt_khgev_test_login">
                    <i class="fas fa-plug"></i> {{Tester et enregistrer la connexion}}
                </button>
                <span id="khgev_login_status" style="margin-left:10px;">
                    <?php if ($hasCachedToken) { ?>
                        <span class="label label-success">{{Jeton en cache}}</span>
                    <?php } else { ?>
                        <span class="label label-default">{{Non testé}}</span>
                    <?php } ?>
                </span>
            </div>
        </div>
        <div class="form-group" id="khgev_language_group">
            <label class="col-lg-4 control-label">{{Langue}}</label>
            <div class="col-lg-2">
                <select class="configKey form-control" data-l1key="language">
                    <?php foreach ($languages as $lang) { ?>
                        <option value="<?php echo $lang; ?>"><?php echo strtoupper($lang); ?></option>
                    <?php } ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Port du démon Python}}</label>
            <div class="col-lg-2">
                <input class="configKey form-control" data-l1key="port_server" type="number" min="1024" max="65535" placeholder="8095" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Quota max de réveils véhicule / jour}}</label>
            <div class="col-lg-2">
                <input class="configKey form-control" data-l1key="force_daily_limit" type="number" min="1" max="50" placeholder="10" />
            </div>
            <div class="col-lg-6">
                <span class="help-block" style="margin:6px 0 0;white-space:nowrap;">{{Protège la batterie 12V et les quotas API (défaut : 10/jour).}}</span>
            </div>
        </div>
        <hr />
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Soutenir le développement}}</label>
            <div class="col-lg-8">
                <a href="https://ko-fi.com/riquet78" target="_blank" rel="noopener noreferrer" class="btn btn-default" style="background-color:#FF5E5B;border-color:#FF5E5B;color:#fff;">
                    <i class="fas fa-coffee"></i> {{M'offrir un café sur Ko-fi}}
                </a>
                <span class="help-block" style="margin:6px 0 0;">{{Ce plugin est gratuit et open-source. Si vous l'appréciez, vous pouvez soutenir sa maintenance sur Ko-fi.}}</span>
            </div>
        </div>
    </fieldset>
</form>

<script>
(function () {
    var $region = $('[data-l1key="region"]');
    var $langGroup = $('#khgev_language_group');
    var $status = $('#khgev_login_status');

    function toggleRegion() {
        $langGroup.toggle($region.val() === 'EU');
    }
    $region.on('change', toggleRegion);
    toggleRegion();

    $('#bt_khgev_test_login').off('click').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop('disabled', true);
        $status.html('<span class="label label-info">{{Connexion en cours...}}</span>');

        $.ajax({
            type: 'POST',
            url: 'plugins/khgev/core/ajax/khgev.ajax.php',
            dataType: 'json',
            data: {
                action: 'testLogin',
                region: $region.val(),
                brand: $('[data-l1key="brand"]').val(),
                username: $('[data-l1key="username"]').val(),
                password: $('[data-l1key="password"]').val(),
                pin: $('[data-l1key="pin"]').val(),
                language: $('[data-l1key="language"]').val()
            }
        }).done(function (resp) {
            if (resp && resp.state === 'ok') {
                var count = (resp.result && resp.result.vehicles_count !== undefined) ? resp.result.vehicles_count : '?';
                $status.html('<span class="label label-success">{{Connecté}} (' + count + ' {{véhicule(s)}})</span>');
                $('#div_alert').showAlert({
                    message: '{{Connexion réussie. Vous pouvez sauvegarder puis (re)démarrer le démon.}}',
                    level: 'success'
                });
            } else {
                var msg = (resp && resp.result) ? resp.result : '{{Erreur de connexion}}';
                $status.html('<span class="label label-danger">{{Échec}}</span>');
                $('#div_alert').showAlert({ message: msg, level: 'danger' });
            }
        }).fail(function () {
            $status.html('<span class="label label-danger">{{Erreur réseau}}</span>');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
})();
</script>
