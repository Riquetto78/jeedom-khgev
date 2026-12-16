<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

if (!class_exists('eqLogic')) {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
}

class khgev extends eqLogic
{
    public const PLUGIN_ID = 'khgev';
    public const RUN_DIR = '/tmp/jeedom/khgev';
    public const PID_FILE = '/tmp/jeedom/khgev/daemon.pid';
    public const CFG_FILE = '/tmp/jeedom/khgev/daemon_cfg.json';

    public static function getApiKey(): string
    {
        $key = config::byKey('apikey', self::PLUGIN_ID, '', true);
        if (empty($key)) {
            $key = config::genKey(48);
            config::save('apikey', $key, self::PLUGIN_ID);
        }
        return $key;
    }

    public static function getDaemonPort(): int
    {
        $port = intval(config::byKey('port_server', self::PLUGIN_ID, 8095));
        return ($port >= 1024 && $port <= 65535) ? $port : 8095;
    }

    public static function getVenvPython(): string
    {
        // Resolve venv directory only (not bin/python3 symlink) so Python reads pyvenv.cfg
        $venvDir = realpath(__DIR__ . '/../../resources/venv');
        return $venvDir ? ($venvDir . '/bin/python3') : '';
    }

    public static function dependancy_info(): array
    {
        $return = [];
        $return['log'] = log::getPathToLog(self::PLUGIN_ID . '_dep');
        $return['progress_file'] = jeedom::getTmpFolder(self::PLUGIN_ID) . '/dependancy';
        $return['state'] = 'nok';

        $venvPython = self::getVenvPython();
        if ($venvPython && is_executable($venvPython)) {
            $hasLib = !empty(glob(__DIR__ . '/../../resources/venv/lib/python*/site-packages/hyundai_kia_connect_api'));
            $hasHttp = !empty(glob(__DIR__ . '/../../resources/venv/lib/python*/site-packages/aiohttp'));
            if ($hasLib && $hasHttp) {
                $return['state'] = 'ok';
            }
        }
        return $return;
    }

    public static function dependancy_install(): array
    {
        log::remove(self::PLUGIN_ID . '_dep');
        $script = realpath(__DIR__ . '/../../resources/install_apt.sh');
        $progress = jeedom::getTmpFolder(self::PLUGIN_ID) . '/dependancy';
        return [
            'script' => $script . ' ' . escapeshellarg($progress),
            'log' => log::getPathToLog(self::PLUGIN_ID . '_dep'),
        ];
    }

    public static function deamon_info(): array
    {
        $return = [];
        $return['log'] = self::PLUGIN_ID . '_daemon';
        $return['launchable'] = 'ok';
        $return['state'] = 'nok';

        $dep = self::dependancy_info();
        if ($dep['state'] !== 'ok') {
            $return['launchable'] = 'nok';
            $return['launchable_message'] = __('Dépendances Python non installées', __FILE__);
            return $return;
        }

        $username = config::byKey('username', self::PLUGIN_ID, '');
        $password = config::byKey('password', self::PLUGIN_ID, '');
        if (empty($username) || empty($password)) {
            $return['launchable'] = 'nok';
            $return['launchable_message'] = __('Email ou mot de passe non configuré', __FILE__);
            return $return;
        }

        if (file_exists(self::PID_FILE)) {
            $pid = intval(trim((string)@file_get_contents(self::PID_FILE)));
            if ($pid > 0 && posix_getsid($pid) !== false) {
                $return['state'] = 'ok';
            }
        }
        return $return;
    }

    public static function deamon_start(): void
    {
        self::deamon_stop();
        $info = self::deamon_info();
        if ($info['launchable'] !== 'ok') {
            throw new Exception(__('Impossible de démarrer le démon : ', __FILE__) . ($info['launchable_message'] ?? ''));
        }

        if (!is_dir(self::RUN_DIR)) {
            mkdir(self::RUN_DIR, 0700, true);
        }
        @chmod(self::RUN_DIR, 0700);

        $cfg = [
            'region' => config::byKey('region', self::PLUGIN_ID, 'EU'),
            'brand' => config::byKey('brand', self::PLUGIN_ID, 'kia'),
            'username' => config::byKey('username', self::PLUGIN_ID, ''),
            'password' => config::byKey('password', self::PLUGIN_ID, ''),
            'pin' => config::byKey('pin', self::PLUGIN_ID, ''),
            'language' => config::byKey('language', self::PLUGIN_ID, 'fr'),
            'port' => self::getDaemonPort(),
            'apikey' => self::getApiKey(),
            'force_daily_limit' => intval(config::byKey('force_daily_limit', self::PLUGIN_ID, 10)),
        ];

        file_put_contents(self::CFG_FILE, json_encode($cfg));
        @chmod(self::CFG_FILE, 0600);

        $venvPython = self::getVenvPython();
        $daemonScript = realpath(__DIR__ . '/../../resources/khgev_daemon/daemon.py');
        $logFile = log::getPathToLog(self::PLUGIN_ID . '_daemon');

        $cmd = sprintf(
            'nohup %s %s --config %s --pid %s >> %s 2>&1 &',
            escapeshellarg($venvPython),
            escapeshellarg($daemonScript),
            escapeshellarg(self::CFG_FILE),
            escapeshellarg(self::PID_FILE),
            escapeshellarg($logFile)
        );
        log::add(self::PLUGIN_ID, 'info', 'Démarrage du démon KHG EV sur le port ' . self::getDaemonPort());
        exec($cmd);

        // Attendre que le serveur HTTP réponde
        for ($i = 0; $i < 10; $i++) {
            usleep(500000);
            try {
                $health = self::callDaemon('/health', 'GET', null, 2);
                if (!empty($health['ok'])) {
                    return;
                }
            } catch (Exception $e) {
                // Continue d'attendre
            }
        }
    }

    public static function deamon_stop(): void
    {
        if (file_exists(self::PID_FILE)) {
            $pid = intval(trim((string)@file_get_contents(self::PID_FILE)));
            if ($pid > 0) {
                @posix_kill($pid, 15);
                for ($i = 0; $i < 15; $i++) {
                    if (@posix_getsid($pid) === false) {
                        break;
                    }
                    usleep(200000);
                }
                if (@posix_getsid($pid) !== false) {
                    @posix_kill($pid, 9);
                }
            }
            @unlink(self::PID_FILE);
        }
        @unlink(self::CFG_FILE);
    }

    public static function callDaemon(string $path, string $method = 'GET', ?array $body = null, int $timeout = 40): array
    {
        $url = 'http://127.0.0.1:' . self::getDaemonPort() . $path;
        $ch = curl_init($url);
        $headers = ['X-API-Key: ' . self::getApiKey()];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $jsonBody = json_encode($body ?? []);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = curl_exec($ch);
        $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new Exception('Erreur de communication avec le démon KHG EV : ' . $curlErr);
        }

        $decoded = json_decode($raw, true);
        if ($httpCode >= 400 || !is_array($decoded)) {
            $errMsg = is_array($decoded) && isset($decoded['error']) ? $decoded['error'] : ('HTTP ' . $httpCode);
            throw new Exception('Démon KHG EV : ' . $errMsg);
        }
        if (isset($decoded['ok']) && $decoded['ok'] === false) {
            throw new Exception('Démon KHG EV : ' . ($decoded['error'] ?? 'erreur inconnue'));
        }
        return $decoded;
    }

    public static function testConnectionStandalone(array $params): array
    {
        // Si le démon tourne, utiliser /test-login sinon exécuter un test court via venv
        $dInfo = self::deamon_info();
        if ($dInfo['state'] === 'ok') {
            return self::callDaemon('/test-login', 'POST', $params, 45);
        }

        $venvPython = self::getVenvPython();
        $daemonDir = realpath(__DIR__ . '/../../resources/khgev_daemon');
        if (!$venvPython || !$daemonDir) {
            throw new Exception(__('Dépendances Python non installées', __FILE__));
        }

        if (!is_dir(self::RUN_DIR)) {
            mkdir(self::RUN_DIR, 0700, true);
        }
        $tmpCfg = self::RUN_DIR . '/test_login_' . uniqid('', true) . '.json';
        file_put_contents($tmpCfg, json_encode($params));
        @chmod($tmpCfg, 0600);

        $script = 'import json,os,sys;sys.path.insert(0,sys.argv[1]);'
            . 'from daemon import DaemonService;'
            . 'import asyncio;'
            . 'p=sys.argv[2];cfg=json.load(open(p));os.unlink(p);'
            . 'svc=DaemonService(cfg);'
            . 'print(json.dumps(asyncio.run(svc.test_login(cfg))))';

        $cmd = sprintf(
            '%s -c %s %s %s 2>&1',
            escapeshellarg($venvPython),
            escapeshellarg($script),
            escapeshellarg($daemonDir),
            escapeshellarg($tmpCfg)
        );
        $out = [];
        $rc = 1;
        exec($cmd, $out, $rc);
        @unlink($tmpCfg);

        $rawOut = trim(implode("\n", $out));
        $json = json_decode($rawOut, true);
        if ($rc !== 0 || !is_array($json) || empty($json['ok'])) {
            throw new Exception(is_array($json) && isset($json['error']) ? $json['error'] : ($rawOut ?: 'Échec connexion'));
        }
        return $json;
    }

    public static function cron(): void
    {
        $dInfo = self::deamon_info();
        if ($dInfo['state'] !== 'ok') {
            return;
        }
        $cars = eqLogic::byType(self::PLUGIN_ID, true);
        foreach ($cars as $car) {
            /** @var khgev $car */
            if (!$car->getLogicalId()) {
                continue;
            }
            $liveCmd = khgevCmd::byEqLogicIdAndLogicalId($car->getId(), 'liveModeEnabled');
            $liveMode = is_object($liveCmd) ? (bool)$liveCmd->execCmd() : false;

            $freqCache = intval($car->getConfiguration('updateFrequency', 15)) * 60;
            $freqForce = intval($car->getConfiguration('updateForceFrequency', 0)) * 60;
            $freqLive = max(1, intval($car->getConfiguration('updateLiveModeFrequency', 3))) * 60;

            $lastCache = intval($car->getConfiguration('lastTimeQueried', 0));
            $lastForce = intval($car->getConfiguration('lastTimeForceQueried', 0));

            $now = time();
            $doForce = ($freqForce > 0 && ($now - $lastForce >= $freqForce))
                || ($liveMode && ($now - $lastForce >= $freqLive));
            $doCache = ($freqCache > 0 && ($now - $lastCache >= $freqCache));

            try {
                if ($doForce) {
                    $car->sync(true);
                } elseif ($doCache) {
                    $car->sync(false);
                }
            } catch (Exception $e) {
                log::add(self::PLUGIN_ID, 'warning', $car->getHumanName() . ' : ' . $e->getMessage());
            }

            try {
                $car->checkJeedomChargeSchedules();
            } catch (Exception $e) {
                log::add(self::PLUGIN_ID, 'warning', $car->getHumanName() . ' (programmation charge) : ' . $e->getMessage());
            }
        }
    }

    public function checkJeedomChargeSchedules(): void
    {
        $vin = $this->getLogicalId();
        if (!$vin) {
            return;
        }
        $nowHM = date('H:i');
        $todayKey = date('Y-m-d') . ' ' . $nowHM;
        $plugCmd = $this->getCmd('info', 'pluged');
        $isPlugged = !is_object($plugCmd) || intval($plugCmd->execCmd()) === 1;

        for ($i = 1; $i <= 2; $i++) {
            if (intval($this->getConfiguration('cfgJeedomSched' . $i . 'Enabled', 0)) !== 1) {
                continue;
            }
            $start = trim((string)$this->getConfiguration('cfgJeedomSched' . $i . 'Start', ''));
            $end = trim((string)$this->getConfiguration('cfgJeedomSched' . $i . 'End', ''));

            if ($start !== '' && $start === $nowHM) {
                $cKey = 'khgev::sched::' . $this->getId() . '::' . $i . '::start';
                if ((string)cache::byKey($cKey)->getValue('') !== $todayKey) {
                    cache::set($cKey, $todayKey, 120);
                    if (!$isPlugged) {
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} ({$start}) démarrage ignoré (véhicule non branché)");
                    } else {
                        self::callDaemon('/vehicles/' . urlencode($vin) . '/charge/start', 'POST');
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} démarrage de charge envoyé ({$start})");
                    }
                }
            }

            if ($end !== '' && $end === $nowHM) {
                $cKey = 'khgev::sched::' . $this->getId() . '::' . $i . '::stop';
                if ((string)cache::byKey($cKey)->getValue('') !== $todayKey) {
                    cache::set($cKey, $todayKey, 120);
                    if (!$isPlugged) {
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} ({$end}) arrêt ignoré (véhicule non branché)");
                    } else {
                        self::callDaemon('/vehicles/' . urlencode($vin) . '/charge/stop', 'POST');
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} arrêt de charge envoyé ({$end})");
                    }
                }
            }
        }
    }

    public static function computeLoaMetrics(
        float $odometer,
        string $startDate,
        string $endDate,
        float $startKm,
        float $maxKm,
        float $thresholdPct,
        ?int $nowTs = null
    ): array {
        $now = $nowTs ?? time();
        $startTs = strtotime($startDate . ' 00:00:00');
        $endTs = strtotime($endDate . ' 23:59:59');

        if ($startTs === false || $endTs === false || $endTs <= $startTs || $maxKm <= $startKm) {
            return [
                'expectedKm' => 0.0,
                'deltaKm' => 0.0,
                'deltaPct' => 0.0,
                'projectedKm' => $odometer,
                'remainingKm' => max(0.0, round($maxKm - $odometer, 1)),
                'remainingDays' => 0,
                'alert' => 0,
                'status' => 'ok',
                'message' => __('Configuration LOA incomplète', __FILE__),
            ];
        }

        $totalDays = max(1.0, ($endTs - $startTs) / 86400.0);
        $elapsedDays = max(0.0, min($totalDays, ($now - $startTs) / 86400.0));
        $remainingDays = (int)max(0, ceil(($endTs - $now) / 86400.0));

        $ratio = $elapsedDays / $totalDays;
        $expectedKm = round($startKm + ($maxKm - $startKm) * $ratio, 1);
        $deltaKm = round($odometer - $expectedKm, 1);
        $expectedDelta = $expectedKm - $startKm;

        if ($elapsedDays >= 1.0 && $expectedDelta > 0.0) {
            $deltaPct = round(($deltaKm / $expectedDelta) * 100.0, 1);
            $projectedKm = round($startKm + (($odometer - $startKm) / $elapsedDays) * $totalDays, 0);
        } else {
            $deltaPct = 0.0;
            $projectedKm = round($odometer, 0);
        }

        $remainingKm = round($maxKm - $odometer, 1);
        $alert = ($elapsedDays >= 1.0 && abs($deltaPct) > $thresholdPct) ? 1 : 0;

        if ($alert === 1) {
            if ($deltaPct > 0) {
                $status = 'over';
                $message = sprintf(
                    'Sur-utilisation LOA : +%.1f%% (+%.1f km vs théorique)',
                    $deltaPct,
                    $deltaKm
                );
            } else {
                $status = 'under';
                $message = sprintf(
                    'Sous-utilisation LOA : %.1f%% (%.1f km vs théorique)',
                    $deltaPct,
                    $deltaKm
                );
            }
        } else {
            $status = 'ok';
            $message = 'OK';
        }

        return [
            'expectedKm' => $expectedKm,
            'deltaKm' => $deltaKm,
            'deltaPct' => $deltaPct,
            'projectedKm' => $projectedKm,
            'remainingKm' => $remainingKm,
            'remainingDays' => $remainingDays,
            'alert' => $alert,
            'status' => $status,
            'message' => $message,
        ];
    }

    public function updateInfoCommand(
        string $logicalId,
        string $name,
        string $subType,
        $value,
        bool $isHistorized = false,
        bool $forceEvent = false,
        string $unite = ''
    ): ?khgevCmd {
        $cmd = khgevCmd::byEqLogicIdAndLogicalId($this->getId(), $logicalId);
        if (!is_object($cmd)) {
            $cmd = new khgevCmd();
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType('info');
            $cmd->setLogicalId($logicalId);
            $cmd->setName($name);
            $cmd->setIsHistorized($isHistorized ? 1 : 0);
        }
        $cmd->setSubType($subType);
        if ($unite !== '' && $cmd->getUnite() === '') {
            $cmd->setUnite($unite);
        }
        $prev = $cmd->getConfiguration('value');
        if ($value !== null) {
            if ($subType === 'binary') {
                $value = $value ? 1 : 0;
            }
            $cmd->setConfiguration('value', $value);
        }
        $cmd->save();

        if ($value !== null && ($prev !== $value || $forceEvent)) {
            $cmd->event($value);
        }
        return $cmd;
    }

    public function defineActionCommand(
        string $logicalId,
        string $name,
        string $subType = 'other',
        ?int $targetInfoId = null
    ): khgevCmd {
        $cmd = khgevCmd::byEqLogicIdAndLogicalId($this->getId(), $logicalId);
        if (!is_object($cmd)) {
            $cmd = new khgevCmd();
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType('action');
            $cmd->setLogicalId($logicalId);
            $cmd->setSubType($subType);
            $cmd->setName($name);
            $cmd->save();
        }
        $changed = false;
        if ($targetInfoId !== null && $targetInfoId !== intval($cmd->getValue())) {
            $cmd->setValue($targetInfoId);
            $changed = true;
        }
        if ($cmd->getSubType() !== $subType) {
            $cmd->setSubType($subType);
            $changed = true;
        }
        if ($changed) {
            $cmd->save();
        }
        return $cmd;
    }

    public function updateLoaMetrics(float $odometer, bool $forceEvent = false): void
    {
        if (intval($this->getConfiguration('loaEnabled', 0)) !== 1) {
            return;
        }
        $startDate = (string)$this->getConfiguration('loaStartDate', '');
        $endDate = (string)$this->getConfiguration('loaEndDate', '');
        $startKm = floatval($this->getConfiguration('loaStartKm', 0));
        $maxKm = floatval($this->getConfiguration('loaMaxKm', 0));
        $threshold = floatval($this->getConfiguration('loaAlertThresholdPct', 10));

        $res = self::computeLoaMetrics($odometer, $startDate, $endDate, $startKm, $maxKm, $threshold);
        $this->updateInfoCommand('loaExpectedKm', __('LOA km théorique', __FILE__), 'numeric', $res['expectedKm'], true, $forceEvent, 'km');
        $this->updateInfoCommand('loaDeltaKm', __('LOA écart km', __FILE__), 'numeric', $res['deltaKm'], true, $forceEvent, 'km');
        $this->updateInfoCommand('loaDeltaPct', __('LOA écart %', __FILE__), 'numeric', $res['deltaPct'], true, $forceEvent, '%');
        $this->updateInfoCommand('loaProjectedKm', __('LOA projection fin contrat', __FILE__), 'numeric', $res['projectedKm'], false, $forceEvent, 'km');
        $this->updateInfoCommand('loaRemainingKm', __('LOA km restants', __FILE__), 'numeric', $res['remainingKm'], false, $forceEvent, 'km');
        $this->updateInfoCommand('loaRemainingDays', __('LOA jours restants', __FILE__), 'numeric', $res['remainingDays'], false, $forceEvent, 'j');
        $this->updateInfoCommand('loaAlert', __('LOA alerte', __FILE__), 'binary', $res['alert'], true, $forceEvent);
        $this->updateInfoCommand('loaStatus', __('LOA statut', __FILE__), 'string', $res['status'], false, $forceEvent);
        $this->updateInfoCommand('loaAlertMessage', __('LOA message alerte', __FILE__), 'string', $res['message'], false, $forceEvent);
    }

    public function sync(bool $force = false): void
    {
        $vin = $this->getLogicalId();
        if (!$vin) {
            return;
        }

        $resp = self::callDaemon('/vehicles/' . urlencode($vin) . '/status?force=' . ($force ? '1' : '0'));
        $data = $resp['data'] ?? null;
        if (!is_array($data)) {
            return;
        }

        $meta = $data['meta'] ?? [];
        if (!empty($meta['model'])) {
            $this->setConfiguration('vehicleModel', $meta['model']);
            $this->updateInfoCommand('vehicleModel', __('modèle', __FILE__), 'string', $meta['model'], false, $force);
        }
        if (!empty($meta['year'])) {
            $this->updateInfoCommand('vehicleYear', __('année', __FILE__), 'string', (string)$meta['year'], false, $force);
        }
        if (!empty($meta['registration_date'])) {
            $this->setConfiguration('vehicleRegDate', $meta['registration_date']);
        }

        // Batterie
        $bat = $data['battery'] ?? [];
        $this->updateInfoCommand('batteryChargeHV', __('batterie HV', __FILE__), 'numeric', $bat['hv_pct'] ?? null, true, $force, '%');
        $this->updateInfoCommand('batteryRemainKwh', __('énergie batterie restante', __FILE__), 'numeric', $bat['remain_kwh'] ?? null, true, $force, 'kWh');
        $this->updateInfoCommand('batteryCapacityKwh', __('capacité batterie', __FILE__), 'numeric', $bat['capacity_kwh'] ?? null, false, $force, 'kWh');
        $this->updateInfoCommand('batterySoH', __('santé batterie SoH', __FILE__), 'numeric', $bat['soh_pct'] ?? null, true, $force, '%');
        $this->updateInfoCommand('batteryVoltage', __('tension batterie HV', __FILE__), 'numeric', $bat['voltage'] ?? null, false, $force, 'V');
        $this->updateInfoCommand('batteryTempMin', __('température batterie min', __FILE__), 'numeric', $bat['temp_min'] ?? null, true, $force, '°C');
        $this->updateInfoCommand('batteryTempMax', __('température batterie max', __FILE__), 'numeric', $bat['temp_max'] ?? null, true, $force, '°C');
        $this->updateInfoCommand('batteryWaterTemp', __('température liquide batterie', __FILE__), 'numeric', $bat['water_temp'] ?? null, false, $force, '°C');
        $this->updateInfoCommand('batteryWinterMode', __('mode hiver batterie', __FILE__), 'binary', $bat['winter_mode'] ?? null, false, $force);
        $this->updateInfoCommand('batteryPrecondition', __('préconditionnement batterie', __FILE__), 'binary', $bat['precondition_enabled'] ?? null, false, $force);
        $this->updateInfoCommand('batteryHeating', __('chauffage batterie actif', __FILE__), 'binary', $bat['heating_state'] ?? null, false, $force);
        $this->updateInfoCommand('batteryCharge12v', __('batterie 12V', __FILE__), 'numeric', $bat['v12_pct'] ?? null, true, $force, '%');
        if (isset($bat['v12_pct']) && $bat['v12_pct'] !== null) {
            $this->batteryStatus(intval($bat['v12_pct']));
        }

        // Charge
        $chg = $data['charging'] ?? [];
        $this->updateInfoCommand('charging', __('en charge', __FILE__), 'binary', $chg['is_charging'] ?? null, true, $force);
        $this->updateInfoCommand('pluged', __('branchée', __FILE__), 'binary', $chg['is_plugged_in'] ?? null, false, $force);
        $this->updateInfoCommand('realTimePowerKw', __('puissance charge', __FILE__), 'numeric', $chg['power_kw'] ?? null, true, $force, 'kW');
        $pwrKw = floatval($chg['power_kw'] ?? 0);
        if (!empty($chg['is_charging']) && $pwrKw > 0 && $pwrKw <= 22.5) {
            $this->setConfiguration('lastAcChargePowerKw', round($pwrKw, 2));
        }
        $lastAcPwr = floatval($this->getConfiguration('lastAcChargePowerKw', 0));
        $this->updateInfoCommand('lastAcChargePowerKw', __('puissance dernière charge AC', __FILE__), 'numeric', $lastAcPwr > 0 ? $lastAcPwr : null, false, $force, 'kW');
        $this->updateInfoCommand('chargingCurrentLevel', __('niveau courant AC', __FILE__), 'numeric', $chg['current_level'] ?? null, false, $force);
        $this->updateInfoCommand('estimatedCurrentChargeDuration', __('durée charge actuelle', __FILE__), 'numeric', $chg['est_current_min'] ?? null, false, $force, 'min');
        $this->updateInfoCommand('estimatedFastChargeDuration', __('durée charge rapide', __FILE__), 'numeric', $chg['est_fast_min'] ?? null, false, $force, 'min');
        $this->updateInfoCommand('estimatedStationChargeDuration', __('durée charge borne', __FILE__), 'numeric', $chg['est_station_min'] ?? null, false, $force, 'min');
        $this->updateInfoCommand('estimatedPortableChargeDuration', __('durée charge prise', __FILE__), 'numeric', $chg['est_portable_min'] ?? null, false, $force, 'min');
        $this->updateInfoCommand('chargePortOpen', __('trappe de charge ouverte', __FILE__), 'binary', $chg['charge_port_open'] ?? null, false, $force);
        $this->updateInfoCommand('firstDepartureEnabled', __('départ 1 actif', __FILE__), 'binary', $chg['first_departure_enabled'] ?? null, false, $force);
        $this->updateInfoCommand('firstDepartureTime', __('heure départ 1', __FILE__), 'string', $chg['first_departure_time'] ?? null, false, $force);
        $this->updateInfoCommand('firstDepartureDays', __('jours départ 1', __FILE__), 'string', $chg['first_departure_days'] ?? null, false, $force);
        $this->updateInfoCommand('secondDepartureEnabled', __('départ 2 actif', __FILE__), 'binary', $chg['second_departure_enabled'] ?? null, false, $force);
        $this->updateInfoCommand('secondDepartureTime', __('heure départ 2', __FILE__), 'string', $chg['second_departure_time'] ?? null, false, $force);
        $this->updateInfoCommand('secondDepartureDays', __('jours départ 2', __FILE__), 'string', $chg['second_departure_days'] ?? null, false, $force);
        $this->updateInfoCommand('offPeakEnabled', __('heures creuses actives', __FILE__), 'binary', $chg['off_peak_enabled'] ?? null, false, $force);
        $this->updateInfoCommand('offPeakStartTime', __('début heures creuses', __FILE__), 'string', $chg['off_peak_start'] ?? null, false, $force);
        $this->updateInfoCommand('offPeakEndTime', __('fin heures creuses', __FILE__), 'string', $chg['off_peak_end'] ?? null, false, $force);

        $vAcLimitCmd = $this->updateInfoCommand('chargeLimitAC', __('limite charge AC', __FILE__), 'numeric', $chg['limit_ac'] ?? null, false, $force, '%');
        $vDcLimitCmd = $this->updateInfoCommand('chargeLimitDC', __('limite charge DC', __FILE__), 'numeric', $chg['limit_dc'] ?? null, false, $force, '%');
        $vV2lCmd = $this->updateInfoCommand('v2lLimit', __('limite V2L', __FILE__), 'numeric', $chg['v2l_limit'] ?? null, false, $force, '%');

        // Conduite & Consommation
        $drv = $data['driving'] ?? [];
        $this->updateInfoCommand('odometer', __('odomètre', __FILE__), 'numeric', $drv['odometer'] ?? null, true, $force, 'km');
        $this->updateInfoCommand('rangeEV', __('autonomie électrique', __FILE__), 'numeric', $drv['range_ev'] ?? null, true, $force, 'km');
        $this->updateInfoCommand('totalRange', __('autonomie totale', __FILE__), 'numeric', $drv['range_total'] ?? null, true, $force, 'km');
        $this->updateInfoCommand('rangeGas', __('autonomie carburant', __FILE__), 'numeric', $drv['range_fuel'] ?? null, false, $force, 'km');
        $this->updateInfoCommand('onTheRoad', __('en route (contact)', __FILE__), 'binary', $drv['engine_running'] ?? null, true, $force);
        $this->updateInfoCommand('powerConsumption30d', __('conso moyenne 30j', __FILE__), 'numeric', $drv['power_consumption_30d_kwh_100km'] ?? null, true, $force, 'kWh/100km');
        $this->updateInfoCommand('totalPowerConsumedWh', __('énergie totale consommée 30j', __FILE__), 'numeric', $drv['total_power_consumed_wh'] ?? null, false, $force, 'Wh');
        $this->updateInfoCommand('totalPowerRegeneratedWh', __('énergie totale régénérée 30j', __FILE__), 'numeric', $drv['total_power_regenerated_wh'] ?? null, false, $force, 'Wh');
        $this->updateInfoCommand('consumptionDrive', __('conso trajet', __FILE__), 'numeric', $drv['consumption_drive'] ?? null, true, $force, 'kWh/100km');
        $this->updateInfoCommand('consumptionAfterCharge', __('conso depuis recharge', __FILE__), 'numeric', $drv['consumption_after_charge'] ?? null, true, $force, 'kWh/100km');
        $this->updateInfoCommand('consumptionAccumulated', __('conso cumulée', __FILE__), 'numeric', $drv['consumption_accumulated'] ?? null, true, $force, 'kWh/100km');

        // Répartition énergie % (dernier jour & 30 jours)
        $eb = $data['energy_breakdown'] ?? [];
        $ld = $eb['latest_day'] ?? null;
        if (is_array($ld)) {
            $this->updateInfoCommand('energyLastDate', __('date dernière conso', __FILE__), 'string', $ld['date'] ?? null, false, $force);
            $this->updateInfoCommand('energyLastDistance', __('distance dernier jour', __FILE__), 'numeric', $ld['distance_km'] ?? null, true, $force, 'km');
            $this->updateInfoCommand('energyLastTotalWh', __('énergie dernier jour', __FILE__), 'numeric', $ld['total_wh'] ?? null, true, $force, 'Wh');
            $this->updateInfoCommand('energyLastRegenWh', __('énergie régénérée dernier jour', __FILE__), 'numeric', $ld['regen_wh'] ?? null, true, $force, 'Wh');
            $this->updateInfoCommand('energyLastPctDriving', __('part conduite dernier jour', __FILE__), 'numeric', $ld['driving_pct'] ?? null, true, $force, '%');
            $this->updateInfoCommand('energyLastPctClimate', __('part clim dernier jour', __FILE__), 'numeric', $ld['climate_pct'] ?? null, true, $force, '%');
            $this->updateInfoCommand('energyLastPctElectronics', __('part électronique dernier jour', __FILE__), 'numeric', $ld['electronics_pct'] ?? null, true, $force, '%');
            $this->updateInfoCommand('energyLastPctBatteryCare', __('part entretien batterie dernier jour', __FILE__), 'numeric', $ld['battery_care_pct'] ?? null, true, $force, '%');
        }
        $c30 = $eb['cumulated_30d'] ?? null;
        if (is_array($c30)) {
            $this->updateInfoCommand('energy30dPctDriving', __('part conduite 30j', __FILE__), 'numeric', $c30['driving_pct'] ?? null, true, $force, '%');
            $this->updateInfoCommand('energy30dPctClimate', __('part clim 30j', __FILE__), 'numeric', $c30['climate_pct'] ?? null, true, $force, '%');
            $this->updateInfoCommand('energy30dPctElectronics', __('part électronique 30j', __FILE__), 'numeric', $c30['electronics_pct'] ?? null, true, $force, '%');
            $this->updateInfoCommand('energy30dPctBatteryCare', __('part entretien batterie 30j', __FILE__), 'numeric', $c30['battery_care_pct'] ?? null, true, $force, '%');
        }

        // Climatisation
        $clm = $data['climate'] ?? [];
        $this->updateInfoCommand('climateActive', __('climatisation active', __FILE__), 'binary', $clm['active'] ?? null, true, $force);
        $this->updateInfoCommand('temperatureSetpoint', __('température clim', __FILE__), 'numeric', $clm['temperature'] ?? null, false, $force, '°C');
        $this->updateInfoCommand('defrost', __('dégivrage avant', __FILE__), 'binary', $clm['defrost'] ?? null, false, $force);
        $this->updateInfoCommand('rearWindowHeat', __('dégivrage arrière', __FILE__), 'binary', $clm['rear_window_heater'] ?? null, false, $force);
        $this->updateInfoCommand('sideMirrorHeat', __('dégivrage rétroviseurs', __FILE__), 'binary', $clm['side_mirror_heater'] ?? null, false, $force);
        $this->updateInfoCommand('steeringwheelHeat', __('volant chauffant', __FILE__), 'binary', $clm['steering_wheel_heater'] ?? null, false, $force);
        $seats = $clm['seats'] ?? [];
        $this->updateInfoCommand('seatFrontLeft', __('siège avant gauche', __FILE__), 'string', $seats['front_left'] ?? null, false, $force);
        $this->updateInfoCommand('seatFrontRight', __('siège avant droit', __FILE__), 'string', $seats['front_right'] ?? null, false, $force);
        $this->updateInfoCommand('seatRearLeft', __('siège arrière gauche', __FILE__), 'string', $seats['rear_left'] ?? null, false, $force);
        $this->updateInfoCommand('seatRearRight', __('siège arrière droit', __FILE__), 'string', $seats['rear_right'] ?? null, false, $force);

        // Châssis & Sécurité
        $chs = $data['chassis'] ?? [];
        $this->updateInfoCommand('locked', __('verrouillée', __FILE__), 'binary', $chs['locked'] ?? null, true, $force);
        $this->updateInfoCommand('hoodOpen', __('capot ouvert', __FILE__), 'binary', $chs['hood_open'] ?? null, false, $force);
        $this->updateInfoCommand('trunkOpen', __('coffre ouvert', __FILE__), 'binary', $chs['trunk_open'] ?? null, false, $force);
        $doors = $chs['doors'] ?? [];
        $this->updateInfoCommand('frontLeftOpen', __('porte avant gauche', __FILE__), 'binary', $doors['fl'] ?? null, false, $force);
        $this->updateInfoCommand('frontRightOpen', __('porte avant droite', __FILE__), 'binary', $doors['fr'] ?? null, false, $force);
        $this->updateInfoCommand('backLeftOpen', __('porte arrière gauche', __FILE__), 'binary', $doors['rl'] ?? null, false, $force);
        $this->updateInfoCommand('backRightOpen', __('porte arrière droite', __FILE__), 'binary', $doors['rr'] ?? null, false, $force);
        $wins = $chs['windows'] ?? [];
        $this->updateInfoCommand('windowFrontLeftOpen', __('vitre avant gauche', __FILE__), 'binary', $wins['fl'] ?? null, false, $force);
        $this->updateInfoCommand('windowFrontRightOpen', __('vitre avant droite', __FILE__), 'binary', $wins['fr'] ?? null, false, $force);
        $this->updateInfoCommand('windowBackLeftOpen', __('vitre arrière gauche', __FILE__), 'binary', $wins['rl'] ?? null, false, $force);
        $this->updateInfoCommand('windowBackRightOpen', __('vitre arrière droite', __FILE__), 'binary', $wins['rr'] ?? null, false, $force);
        $tires = $chs['tires'] ?? [];
        $this->updateInfoCommand('allTirePressureWarningLamp', __('alerte pression pneus', __FILE__), 'binary', $tires['all'] ?? null, false, $force);
        $this->updateInfoCommand('frontLeftTirePressureWarningLamp', __('alerte pneu avant gauche', __FILE__), 'binary', $tires['fl'] ?? null, false, $force);
        $this->updateInfoCommand('frontRightTirePressureWarningLamp', __('alerte pneu avant droit', __FILE__), 'binary', $tires['fr'] ?? null, false, $force);
        $this->updateInfoCommand('backLeftTirePressureWarningLamp', __('alerte pneu arrière gauche', __FILE__), 'binary', $tires['rl'] ?? null, false, $force);
        $this->updateInfoCommand('backRightTirePressureWarningLamp', __('alerte pneu arrière droit', __FILE__), 'binary', $tires['rr'] ?? null, false, $force);
        $this->updateInfoCommand('washerFluidWarning', __('alerte lave-glace', __FILE__), 'binary', $chs['washer_fluid_warning'] ?? null, false, $force);
        $this->updateInfoCommand('brakeFluidWarning', __('alerte liquide de frein', __FILE__), 'binary', $chs['brake_fluid_warning'] ?? null, false, $force);
        $this->updateInfoCommand('smartKeyBatteryWarning', __('alerte pile clé', __FILE__), 'binary', $chs['smart_key_battery_warning'] ?? null, false, $force);
        $this->updateInfoCommand('valetModeActive', __('mode voiturier actif', __FILE__), 'binary', $chs['valet_mode_active'] ?? null, false, $force);

        // Position GPS (protection contre 0,0)
        $loc = $data['location'] ?? [];
        if (isset($loc['latitude'], $loc['longitude']) && ($loc['latitude'] != 0 || $loc['longitude'] != 0)) {
            $this->updateInfoCommand('lat', __('latitude', __FILE__), 'numeric', $loc['latitude'], true, $force);
            $this->updateInfoCommand('long', __('longitude', __FILE__), 'numeric', $loc['longitude'], true, $force);
        }

        $this->updateInfoCommand('lastCommunication', __('dernière mise à jour véhicule', __FILE__), 'string', $data['updated_at'] ?? null, false, $force);

        // Calcul LOA local (0 appel API)
        if (isset($drv['odometer']) && is_numeric($drv['odometer'])) {
            $this->updateLoaMetrics(floatval($drv['odometer']), $force);
        }

        // Actions
        $this->defineActionCommand('refresh', __('rafraîchir (cache serveur)', __FILE__));
        $this->defineActionCommand('refreshForce', __('rafraîchir (réveil véhicule)', __FILE__));
        $this->defineActionCommand('lock', __('verrouiller', __FILE__));
        $this->defineActionCommand('unlock', __('déverrouiller', __FILE__));
        $this->defineActionCommand('startCharging', __('démarrer la charge', __FILE__));
        $this->defineActionCommand('stopCharging', __('arrêter la charge', __FILE__));
        $this->defineActionCommand('openChargePort', __('ouvrir trappe de charge', __FILE__));
        $this->defineActionCommand('closeChargePort', __('fermer trappe de charge', __FILE__));
        $this->defineActionCommand('startClimateWinter', __('lancer profil Hiver', __FILE__));
        $this->defineActionCommand('startClimateSummer', __('lancer profil Été', __FILE__));
        $this->defineActionCommand('stopClimate', __('arrêter la climatisation', __FILE__));
        $this->defineActionCommand('hazardLights', __('allumer feux de détresse', __FILE__));
        $this->defineActionCommand('liveStart', __('activer mode live', __FILE__));
        $this->defineActionCommand('liveStop', __('désactiver mode live', __FILE__));

        if (is_object($vAcLimitCmd)) {
            $this->defineActionCommand('setChargeLimitAC', __('définir limite charge AC', __FILE__), 'slider', intval($vAcLimitCmd->getId()));
        }
        if (is_object($vDcLimitCmd)) {
            $this->defineActionCommand('setChargeLimitDC', __('définir limite charge DC', __FILE__), 'slider', intval($vDcLimitCmd->getId()));
        }
        if (is_object($vV2lCmd)) {
            $this->defineActionCommand('setV2lLimit', __('définir limite V2L', __FILE__), 'slider', intval($vV2lCmd->getId()));
        }

        $now = time();
        $this->setConfiguration('lastTimeQueried', (string)$now);
        if ($force) {
            $this->setConfiguration('lastTimeForceQueried', (string)$now);
        }
        $this->save(true);
    }

    public function startClimateProfile(string $season): array
    {
        $prefix = ($season === 'summer') ? 'summer' : 'winter';
        $payload = [
            'temperature' => floatval($this->getConfiguration($prefix . 'Temp', $season === 'summer' ? 19.0 : 22.0)),
            'duration' => intval($this->getConfiguration($prefix . 'Duration', 10)),
            'defrost' => intval($this->getConfiguration($prefix . 'Defrost', $season === 'summer' ? 0 : 1)) === 1,
            'climate' => true,
            'heating' => intval($this->getConfiguration($prefix . 'RearDefrost', $season === 'summer' ? 0 : 1)),
            'steering_wheel' => intval($this->getConfiguration($prefix . 'SteeringWheel', $season === 'summer' ? 0 : 1)),
            'front_left_seat' => intval($this->getConfiguration($prefix . 'SeatFL', 0)),
            'front_right_seat' => intval($this->getConfiguration($prefix . 'SeatFR', 0)),
            'rear_left_seat' => intval($this->getConfiguration($prefix . 'SeatRL', 0)),
            'rear_right_seat' => intval($this->getConfiguration($prefix . 'SeatRR', 0)),
        ];
        return self::callDaemon('/vehicles/' . urlencode($this->getLogicalId()) . '/climate/start', 'POST', $payload);
    }

    public function applyChargeSettings(): array
    {
        $vin = urlencode($this->getLogicalId());
        $ac = intval($this->getConfiguration('cfgLimitAC', 80));
        $dc = intval($this->getConfiguration('cfgLimitDC', 80));
        $res = self::callDaemon('/vehicles/' . $vin . '/charge/limits', 'POST', ['ac' => $ac, 'dc' => $dc]);

        $curr = intval($this->getConfiguration('cfgChargingCurrent', 1));
        if ($curr >= 1 && $curr <= 3) {
            self::callDaemon('/vehicles/' . $vin . '/charge/current', 'POST', ['level' => $curr]);
        }

        $v2l = intval($this->getConfiguration('cfgV2lLimit', 20));
        if ($v2l >= 20 && $v2l <= 80) {
            try {
                self::callDaemon('/vehicles/' . $vin . '/v2l/limit', 'POST', ['limit' => $v2l]);
            } catch (Exception $e) {
                log::add(self::PLUGIN_ID, 'warning', 'V2L limit: ' . $e->getMessage());
            }
        }
        return $res;
    }

    public function applyScheduleSettings(): array
    {
        $vin = urlencode($this->getLogicalId());
        $sched = [
            'charging_enabled' => intval($this->getConfiguration('cfgSchedChargeEnabled', 0)) === 1,
            'off_peak_charge_only' => intval($this->getConfiguration('cfgOffPeakOnly', 0)) === 1,
            'off_peak_start' => (string)$this->getConfiguration('cfgOffPeakStart', '22:00'),
            'off_peak_end' => (string)$this->getConfiguration('cfgOffPeakEnd', '06:00'),
            'climate_enabled' => intval($this->getConfiguration('cfgSchedClimateEnabled', 0)) === 1,
            'temperature' => floatval($this->getConfiguration('cfgSchedTemp', 21.0)),
            'defrost' => intval($this->getConfiguration('cfgSchedDefrost', 0)) === 1,
            'first_departure' => [
                'enabled' => intval($this->getConfiguration('cfgDep1Enabled', 0)) === 1,
                'time' => (string)$this->getConfiguration('cfgDep1Time', '07:30'),
                'days' => [1, 2, 3, 4, 5],
            ],
            'second_departure' => [
                'enabled' => intval($this->getConfiguration('cfgDep2Enabled', 0)) === 1,
                'time' => (string)$this->getConfiguration('cfgDep2Time', '18:00'),
                'days' => [0, 6],
            ],
        ];
        $res = self::callDaemon('/vehicles/' . $vin . '/charge/schedule', 'POST', $sched);
        $this->updateInfoCommand('firstDepartureEnabled', __('départ 1 actif', __FILE__), 'binary', $sched['first_departure']['enabled'] ? 1 : 0, false, true);
        $this->updateInfoCommand('firstDepartureTime', __('heure départ 1', __FILE__), 'string', $sched['first_departure']['time'], false, true);
        $this->updateInfoCommand('secondDepartureEnabled', __('départ 2 actif', __FILE__), 'binary', $sched['second_departure']['enabled'] ? 1 : 0, false, true);
        $this->updateInfoCommand('secondDepartureTime', __('heure départ 2', __FILE__), 'string', $sched['second_departure']['time'], false, true);
        $this->updateInfoCommand('offPeakEnabled', __('heures creuses actives', __FILE__), 'binary', $sched['off_peak_charge_only'] ? 1 : 0, false, true);
        $this->updateInfoCommand('offPeakStartTime', __('début heures creuses', __FILE__), 'string', $sched['off_peak_start'], false, true);
        $this->updateInfoCommand('offPeakEndTime', __('fin heures creuses', __FILE__), 'string', $sched['off_peak_end'], false, true);
        return $res;
    }

    public function setLiveMode(bool $enabled): void
    {
        $this->updateInfoCommand('liveModeEnabled', __('mode live actif', __FILE__), 'binary', $enabled ? 1 : 0, false, true);
    }

    public function preInsert(): void
    {
        $this->setConfiguration('updateFrequency', '15');
        $this->setConfiguration('updateForceFrequency', '0');
        $this->setConfiguration('updateLiveModeFrequency', '3');
        $this->setConfiguration('widgetTemplate', 1);
        $this->setConfiguration('vehicleImage', 'ev4_bleu_fusion.png');
        $this->setConfiguration('winterTemp', 22);
        $this->setConfiguration('winterDuration', 10);
        $this->setConfiguration('winterDefrost', 1);
        $this->setConfiguration('winterRearDefrost', 1);
        $this->setConfiguration('winterSteeringWheel', 1);
        $this->setConfiguration('summerTemp', 19);
        $this->setConfiguration('summerDuration', 10);
        $this->setConfiguration('loaAlertThresholdPct', 10);
        $this->setIsEnable(1);
        $this->setIsVisible(1);
    }

    public function postSave(): void
    {
        if ($this->getLogicalId() && $this->getIsEnable()) {
            $dInfo = self::deamon_info();
            if ($dInfo['state'] === 'ok') {
                try {
                    $this->sync(false);
                } catch (Exception $e) {
                    log::add(self::PLUGIN_ID, 'warning', 'Sync postSave : ' . $e->getMessage());
                }
            }
        }
    }

    public function toHtml($_version = 'dashboard')
    {
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        if (intval($this->getConfiguration('widgetTemplate', 1)) !== 1) {
            return parent::toHtml($_version);
        }

        $version = jeedom::versionAlias($_version);
        $keys = [
            'batteryChargeHV', 'batteryRemainKwh', 'batteryCapacityKwh', 'batterySoH', 'batteryCharge12v',
            'charging', 'pluged', 'realTimePowerKw', 'lastAcChargePowerKw', 'chargeLimitAC', 'chargeLimitDC',
            'estimatedCurrentChargeDuration', 'estimatedStationChargeDuration', 'odometer', 'rangeEV', 'totalRange',
            'firstDepartureEnabled', 'firstDepartureTime', 'firstDepartureDays',
            'secondDepartureEnabled', 'secondDepartureTime', 'secondDepartureDays',
            'offPeakEnabled', 'offPeakStartTime', 'offPeakEndTime',
            'powerConsumption30d', 'consumptionDrive', 'consumptionAfterCharge', 'consumptionAccumulated',
            'energyLastPctDriving', 'energyLastPctClimate', 'energyLastPctElectronics', 'energyLastPctBatteryCare',
            'climateActive', 'temperatureSetpoint', 'defrost', 'steeringwheelHeat',
            'locked', 'hoodOpen', 'trunkOpen', 'frontLeftOpen', 'frontRightOpen', 'backLeftOpen', 'backRightOpen',
            'allTirePressureWarningLamp', 'washerFluidWarning', 'brakeFluidWarning', 'smartKeyBatteryWarning',
            'lat', 'long', 'lastCommunication',
            'loaExpectedKm', 'loaDeltaKm', 'loaDeltaPct', 'loaAlert', 'loaStatus', 'loaAlertMessage',
            'liveModeEnabled',
        ];
        foreach ($keys as $k) {
            $cmd = $this->getCmd('info', $k);
            if (is_object($cmd)) {
                $replace['#' . $k . '#'] = $cmd->execCmd();
                $replace['#' . $k . '_id#'] = $cmd->getId();
            } else {
                $replace['#' . $k . '#'] = '';
                $replace['#' . $k . '_id#'] = '';
            }
        }

        $actions = [
            'refresh', 'refreshForce', 'lock', 'unlock', 'startCharging', 'stopCharging',
            'startClimateWinter', 'startClimateSummer', 'stopClimate', 'liveStart', 'liveStop',
        ];
        foreach ($actions as $act) {
            $cmd = $this->getCmd('action', $act);
            $replace['#action_' . $act . '_id#'] = is_object($cmd) ? $cmd->getId() : '';
        }

        $img = basename((string)$this->getConfiguration('vehicleImage', 'ev4_bleu_fusion.png'));
        if ($img === '' || $img === 'Kia-EV4-earth-gls.avif' || $img === 'Kia-EV4-earth-gls.png') {
            $img = 'ev4_bleu_fusion.png';
        }
        $imgPath = __DIR__ . '/../../data/img/vehicles/' . $img;
        $imgVer = file_exists($imgPath) ? ('?v=' . filemtime($imgPath)) : '';
        $replace['#vehicle_image#'] = 'plugins/' . self::PLUGIN_ID . '/data/img/vehicles/' . $img . $imgVer;

        $imgPlugged = basename((string)$this->getConfiguration('vehicleImagePlugged', ''));
        if ($imgPlugged === '') {
            $autoPlugged = pathinfo($img, PATHINFO_FILENAME) . '_branchee.' . pathinfo($img, PATHINFO_EXTENSION);
            $autoPath = __DIR__ . '/../../data/img/vehicles/' . $autoPlugged;
            $imgPlugged = file_exists($autoPath) ? $autoPlugged : $img;
        }
        $imgPluggedPath = __DIR__ . '/../../data/img/vehicles/' . $imgPlugged;
        $imgPluggedVer = file_exists($imgPluggedPath) ? ('?v=' . filemtime($imgPluggedPath)) : '';
        $replace['#vehicle_image_plugged#'] = 'plugins/' . self::PLUGIN_ID . '/data/img/vehicles/' . $imgPlugged . $imgPluggedVer;
        $replace['#loa_enabled#'] = intval($this->getConfiguration('loaEnabled', 0));
        $replace['#vehicle_model#'] = (string)$this->getConfiguration('vehicleModel', $this->getName());

        $tplPath = ($version === 'mobile') ? 'mobile' : 'dashboard';
        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $tplPath, 'khgev.template', self::PLUGIN_ID)));
    }
}

class khgevCmd extends cmd
{
    public function execute($_options = [])
    {
        /** @var khgev $eq */
        $eq = $this->getEqLogic();
        $vin = $eq->getLogicalId();
        $logicalId = $this->getLogicalId();
        if (!$vin) {
            return;
        }

        switch ($logicalId) {
            case 'refresh':
                $eq->sync(false);
                break;
            case 'refreshForce':
                $eq->sync(true);
                break;
            case 'lock':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/lock', 'POST');
                break;
            case 'unlock':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/unlock', 'POST');
                break;
            case 'startCharging':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/start', 'POST');
                break;
            case 'stopCharging':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/stop', 'POST');
                break;
            case 'openChargePort':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/port', 'POST', ['action' => 'open']);
                break;
            case 'closeChargePort':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/port', 'POST', ['action' => 'close']);
                break;
            case 'startClimateWinter':
                $eq->startClimateProfile('winter');
                break;
            case 'startClimateSummer':
                $eq->startClimateProfile('summer');
                break;
            case 'stopClimate':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/climate/stop', 'POST');
                break;
            case 'setChargeLimitAC':
                $ac = max(50, min(100, intval(round(floatval($_options['slider'] ?? 80) / 10) * 10)));
                $dcCmd = $eq->getCmd('info', 'chargeLimitDC');
                $dc = is_object($dcCmd) ? intval($dcCmd->execCmd()) : 80;
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/limits', 'POST', ['ac' => $ac, 'dc' => $dc]);
                $eq->updateInfoCommand('chargeLimitAC', __('limite charge AC', __FILE__), 'numeric', $ac, false, true, '%');
                break;
            case 'setChargeLimitDC':
                $dc = max(50, min(100, intval(round(floatval($_options['slider'] ?? 80) / 10) * 10)));
                $acCmd = $eq->getCmd('info', 'chargeLimitAC');
                $ac = is_object($acCmd) ? intval($acCmd->execCmd()) : 80;
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/limits', 'POST', ['ac' => $ac, 'dc' => $dc]);
                $eq->updateInfoCommand('chargeLimitDC', __('limite charge DC', __FILE__), 'numeric', $dc, false, true, '%');
                break;
            case 'setV2lLimit':
                $lim = max(20, min(80, intval($_options['slider'] ?? 20)));
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/v2l/limit', 'POST', ['limit' => $lim]);
                $eq->updateInfoCommand('v2lLimit', __('limite V2L', __FILE__), 'numeric', $lim, false, true, '%');
                break;
            case 'hazardLights':
                khgev::callDaemon('/vehicles/' . urlencode($vin) . '/hazard', 'POST', ['horn' => false]);
                break;
            case 'liveStart':
                $eq->setLiveMode(true);
                break;
            case 'liveStop':
                $eq->setLiveMode(false);
                break;
            default:
                throw new Exception('Action inconnue : ' . $logicalId);
        }
    }
}
