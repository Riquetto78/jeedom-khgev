<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    ajax::init();
    $action = init('action');

    if ($action === 'testLogin') {
        $params = [
            'region' => init('region', 'EU'),
            'brand' => init('brand', 'kia'),
            'username' => init('username', ''),
            'password' => init('password', ''),
            'pin' => init('pin', ''),
            'language' => init('language', 'fr'),
        ];
        $res = khgev::testConnectionStandalone($params);
        ajax::success($res);
    }

    if ($action === 'getVehicles') {
        $res = khgev::callDaemon('/vehicles', 'GET');
        ajax::success($res['vehicles'] ?? []);
    }

    if ($action === 'applyProfile') {
        $eqId = intval(init('eqLogic_id'));
        $profile = init('profile');
        /** @var khgev $eq */
        $eq = khgev::byId($eqId);
        if (!is_object($eq) || $eq->getEqType_name() !== 'khgev') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        if ($profile === 'winter' || $profile === 'summer') {
            $res = $eq->startClimateProfile($profile);
            ajax::success($res);
        } elseif ($profile === 'charge') {
            $res = $eq->applyChargeSettings();
            ajax::success($res);
        } elseif ($profile === 'schedule') {
            $res = $eq->applyScheduleSettings();
            ajax::success($res);
        } else {
            throw new Exception(__('Profil inconnu', __FILE__));
        }
    }

    throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . $action);
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
