<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

$plugin = plugin::byId('khgev');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());

$internalUrl = network::getNetworkAccess('internal', 'proto:dns:port');
$externalUrl = network::getNetworkAccess('external', 'proto:dns:port');
$baseUrl = empty($externalUrl) ? $internalUrl : $externalUrl;
$apiKey = khgev::getApiKey();

$listedCars = [];
try {
    $dInfo = khgev::deamon_info();
    if ($dInfo['state'] === 'ok') {
        $resp = khgev::callDaemon('/vehicles', 'GET', null, 10);
        $listedCars = $resp['vehicles'] ?? [];
    }
} catch (Exception $e) {
    $listedCars = [];
}

$vehicleImgs = [];
$imgDir = __DIR__ . '/../../data/img/vehicles';
if (is_dir($imgDir)) {
    foreach (scandir($imgDir) as $f) {
        if ($f !== '.' && $f !== '..' && preg_match('/\.(svg|png|jpe?g|webp|avif)$/i', $f)) {
            $vehicleImgs[] = $f;
        }
    }
}
if (empty($vehicleImgs)) {
    $vehicleImgs[] = 'generic_ev.svg';
}
?>

<div class="row row-overflow">
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <div class="eqLogicThumbnailContainer">
            <div class="cursor eqLogicAction logoPrimary" data-action="add">
                <i class="fas fa-plus-circle"></i>
                <br>
                <span>{{Ajouter}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i>
                <br>
                <span>{{Configuration}}</span>
            </div>
        </div>
        <legend><i class="fas fa-car"></i> {{Mes véhicules KHG EV}}</legend>
        <input class="form-control" placeholder="{{Rechercher}}" id="in_searchEqlogic" />
        <div class="eqLogicThumbnailContainer">
            <?php
            foreach ($eqLogics as $car) {
                $opacity = $car->getIsEnable() ? '' : 'disableCard';
                echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $car->getId() . '">';
                echo '<img src="' . $plugin->getPathImgIcon() . '"/>';
                echo '<br>';
                echo '<span class="name">' . $car->getHumanName(true, true) . '</span>';
                echo '</div>';
            }
            ?>
        </div>
    </div>

    <div class="col-xs-12 eqLogic" style="display: none;">
        <div class="input-group pull-right" style="display:inline-flex">
            <span class="input-group-btn">
                <a class="btn btn-default btn-sm eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</a>
                <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
                <a class="btn btn-danger btn-sm eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
            </span>
        </div>

        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
            <li role="presentation"><a href="#controltab" role="tab" data-toggle="tab"><i class="fas fa-sliders-h"></i> {{Contrôle & Profils}}</a></li>
            <li role="presentation"><a href="#commandtab" role="tab" data-toggle="tab"><i class="fas fa-list-alt"></i> {{Commandes}}</a></li>
            <li role="presentation"><a href="#livetab" role="tab" data-toggle="tab"><i class="fas fa-wifi"></i> {{Mode live}}</a></li>
        </ul>

        <div class="tab-content" style="height:calc(100% - 50px);overflow:auto;overflow-x:hidden;">
            <!-- Onglet Équipement -->
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <br />
                <form class="form-horizontal">
                    <fieldset>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Nom du véhicule}}</label>
                            <div class="col-sm-3">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;" />
                                <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom du véhicule}}" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Objet parent}}</label>
                            <div class="col-sm-3">
                                <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                                    <option value="">{{Aucun}}</option>
                                    <?php
                                    foreach (jeeObject::all() as $object) {
                                        echo '<option value="' . $object->getId() . '">' . $object->getName() . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Catégories}}</label>
                            <div class="col-sm-9">
                                <?php
                                foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                                    echo '<label class="checkbox-inline">';
                                    echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" />' . $value['name'];
                                    echo '</label>';
                                }
                                ?>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-9">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked />{{Actif}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked />{{Visible}}</label>
                            </div>
                        </div>

                        <legend><i class="fas fa-car"></i> {{Identification & Affichage}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Véhicule (VIN)}}</label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="logicalId">
                                    <option value="">{{Sélectionner un véhicule}}</option>
                                    <?php
                                    foreach ($listedCars as $c) {
                                        $vin = htmlspecialchars((string)($c['vin'] ?? ''), ENT_QUOTES);
                                        $label = htmlspecialchars(($c['name'] ?? $c['model'] ?? 'Véhicule') . ' (' . ($c['vin'] ?? '') . ')', ENT_QUOTES);
                                        echo '<option value="' . $vin . '">' . $label . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Image (débranchée)}}</label>
                            <div class="col-sm-4" style="display:flex;gap:6px;align-items:center;">
                                <select id="sel_khgev_img_unplugged" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="vehicleImage">
                                    <?php foreach ($vehicleImgs as $imgFile) { ?>
                                        <option value="<?php echo htmlspecialchars($imgFile, ENT_QUOTES); ?>"><?php echo htmlspecialchars($imgFile); ?></option>
                                    <?php } ?>
                                </select>
                                <button type="button" class="btn btn-default btn-sm bt_khgev_upload_img" data-target="#sel_khgev_img_unplugged" title="{{Téléverser une image}}"><i class="fas fa-upload"></i> {{Téléverser}}</button>
                            </div>
                            <div class="col-sm-4">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTemplate" checked />{{Utiliser le widget KHG EV}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Image (branchée)}}</label>
                            <div class="col-sm-4" style="display:flex;gap:6px;align-items:center;">
                                <select id="sel_khgev_img_plugged" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="vehicleImagePlugged">
                                    <option value="">{{Automatique (*_branchee / identique)}}</option>
                                    <?php foreach ($vehicleImgs as $imgFile) { ?>
                                        <option value="<?php echo htmlspecialchars($imgFile, ENT_QUOTES); ?>"><?php echo htmlspecialchars($imgFile); ?></option>
                                    <?php } ?>
                                </select>
                                <button type="button" class="btn btn-default btn-sm bt_khgev_upload_img" data-target="#sel_khgev_img_plugged" title="{{Téléverser une image}}"><i class="fas fa-upload"></i> {{Téléverser}}</button>
                            </div>
                            <input type="file" id="in_khgev_img_upload" accept=".png,.jpg,.jpeg,.webp,.svg" style="display:none;" />
                        </div>

                        <legend><i class="fas fa-sync-alt"></i> {{Actualisation des données}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Fréquence cache serveur (sans réveil)}}</label>
                            <div class="col-sm-2">
                                <div class="input-group">
                                    <input type="number" min="0" step="1" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="updateFrequency" placeholder="15" />
                                    <span class="input-group-addon">min</span>
                                </div>
                            </div>
                            <span class="help-block col-sm-6">{{0 pour désactiver. Défaut : 15 min (pas de sollicitation de la batterie 12V).}}</span>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Fréquence réveil véhicule}}</label>
                            <div class="col-sm-2">
                                <div class="input-group">
                                    <input type="number" min="0" step="1" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="updateForceFrequency" placeholder="0" />
                                    <span class="input-group-addon">min</span>
                                </div>
                            </div>
                            <span class="help-block col-sm-6">{{0 pour manuel uniquement, ou 360 min (6h) max conseillé (quota API Kia).}}</span>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Fréquence mode live}}</label>
                            <div class="col-sm-2">
                                <div class="input-group">
                                    <input type="number" min="1" step="1" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="updateLiveModeFrequency" placeholder="3" />
                                    <span class="input-group-addon">min</span>
                                </div>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <!-- Onglet Contrôle & Profils -->
            <div role="tabpanel" class="tab-pane" id="controltab">
                <br />
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> {{Sauvegardez l'équipement après toute modification de paramètre avant de lancer ou d'appliquer un profil au véhicule.}}
                </div>
                <form class="form-horizontal">
                    <div class="row">
                        <!-- Bloc Hiver -->
                        <div class="col-md-6">
                            <div class="panel panel-primary">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-snowflake"></i> {{Profil Hiver}}
                                        <button type="button" class="btn btn-xs btn-default pull-right bt_khgev_apply_profile" data-profile="winter"><i class="fas fa-play"></i> {{Lancer profil Hiver}}</button>
                                    </h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Température cible (°C)}}</label>
                                        <div class="col-sm-4"><input type="number" step="0.5" min="14" max="30" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="winterTemp" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Durée (min)}}</label>
                                        <div class="col-sm-4"><input type="number" min="1" max="30" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="winterDuration" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Dégivrages & Volant}}</label>
                                        <div class="col-sm-7">
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="winterDefrost" />{{Pare-brise}}</label>
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="winterRearDefrost" />{{Lunette/Rétros}}</label>
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="winterSteeringWheel" />{{Volant}}</label>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Sièges chauffants (0-3)}}</label>
                                        <div class="col-sm-7">
                                            <div class="row">
                                                <div class="col-xs-3"><small>AVG</small><input type="number" min="0" max="3" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="winterSeatFL" /></div>
                                                <div class="col-xs-3"><small>AVD</small><input type="number" min="0" max="3" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="winterSeatFR" /></div>
                                                <div class="col-xs-3"><small>ARG</small><input type="number" min="0" max="3" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="winterSeatRL" /></div>
                                                <div class="col-xs-3"><small>ARD</small><input type="number" min="0" max="3" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="winterSeatRR" /></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc Été -->
                        <div class="col-md-6">
                            <div class="panel panel-warning">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-sun"></i> {{Profil Été}}
                                        <button type="button" class="btn btn-xs btn-default pull-right bt_khgev_apply_profile" data-profile="summer"><i class="fas fa-play"></i> {{Lancer profil Été}}</button>
                                    </h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Température cible (°C)}}</label>
                                        <div class="col-sm-4"><input type="number" step="0.5" min="14" max="30" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="summerTemp" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Durée (min)}}</label>
                                        <div class="col-sm-4"><input type="number" min="1" max="30" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="summerDuration" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Ventilation sièges (0/niv)}}</label>
                                        <div class="col-sm-7">
                                            <div class="row">
                                                <div class="col-xs-3"><small>AVG</small><input type="number" min="0" max="8" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="summerSeatFL" /></div>
                                                <div class="col-xs-3"><small>AVD</small><input type="number" min="0" max="8" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="summerSeatFR" /></div>
                                                <div class="col-xs-3"><small>ARG</small><input type="number" min="0" max="8" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="summerSeatRL" /></div>
                                                <div class="col-xs-3"><small>ARD</small><input type="number" min="0" max="8" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="summerSeatRR" /></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Bloc Charge (Limites & V2L) -->
                        <div class="col-md-6">
                            <div class="panel panel-success">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-charging-station"></i> {{Charge (Limites & V2L)}}
                                        <button type="button" class="btn btn-xs btn-default pull-right bt_khgev_apply_profile" data-profile="charge"><i class="fas fa-upload"></i> {{Appliquer}}</button>
                                    </h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Limite charge AC / DC (%)}}</label>
                                        <div class="col-sm-3"><input type="number" min="50" max="100" step="10" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgLimitAC" placeholder="AC (80)" /></div>
                                        <div class="col-sm-3"><input type="number" min="50" max="100" step="10" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgLimitDC" placeholder="DC (80)" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Courant AC / Limite V2L (%)}}</label>
                                        <div class="col-sm-3">
                                            <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgChargingCurrent">
                                                <option value="1">100% (Max)</option>
                                                <option value="2">90% (Réduit)</option>
                                                <option value="3">60% (Min)</option>
                                            </select>
                                        </div>
                                        <div class="col-sm-3"><input type="number" min="20" max="80" step="5" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgV2lLimit" placeholder="V2L (20)" /></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc Programmation -->
                        <div class="col-md-6">
                            <div class="panel panel-default">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-calendar-alt"></i> {{Programmation (Heures creuses & Départs)}}
                                        <button type="button" class="btn btn-xs btn-primary pull-right bt_khgev_apply_profile" data-profile="schedule"><i class="fas fa-upload"></i> {{Envoyer à la voiture}}</button>
                                    </h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Options de programmation}}</label>
                                        <div class="col-sm-7">
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgSchedChargeEnabled" />{{Charge programmée}}</label>
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgOffPeakOnly" />{{Heures creuses uniquement}}</label>
                                            <div class="help-block" style="margin-top:4px;margin-bottom:0;font-size:11px;">
                                                {{« Heures creuses uniquement » : si coché, la voiture ne charge que dans la plage définie ; sinon elle privilégie cette plage mais peut démarrer plus tôt pour atteindre la limite à temps.}}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Heures creuses (Début / Fin)}}</label>
                                        <div class="col-sm-3"><input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgOffPeakStart" /></div>
                                        <div class="col-sm-3"><input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgOffPeakEnd" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Départ 1 (Semaine)}}</label>
                                        <div class="col-sm-7" style="display:flex;align-items:center;gap:10px;">
                                            <label class="checkbox-inline" style="margin:0;padding-top:0;"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgDep1Enabled" /> {{Actif}}</label>
                                            <input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgDep1Time" style="width:110px;" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Départ 2 (Week-end)}}</label>
                                        <div class="col-sm-7" style="display:flex;align-items:center;gap:10px;">
                                            <label class="checkbox-inline" style="margin:0;padding-top:0;"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgDep2Enabled" /> {{Actif}}</label>
                                            <input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgDep2Time" style="width:110px;" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Clim au départ / Temp. / Dégivrage}}</label>
                                        <div class="col-sm-7">
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgSchedClimateEnabled" />{{Activer clim}}</label>
                                            <input type="number" step="0.5" min="17" max="27" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgSchedTemp" placeholder="21" style="width:70px;display:inline-block;margin:0 6px;" />
                                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgSchedDefrost" />{{Dégivrage}}</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Bloc Suivi LOA -->
                        <div class="col-md-6">
                            <div class="panel panel-info">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-file-contract"></i> {{Suivi LOA (Location avec Option d'Achat)}}</h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Activer le suivi LOA}}</label>
                                        <div class="col-sm-4">
                                            <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="loaEnabled" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Date début / Date fin}}</label>
                                        <div class="col-sm-3"><input type="date" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="loaStartDate" /></div>
                                        <div class="col-sm-3"><input type="date" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="loaEndDate" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Km initial / Km max contrat}}</label>
                                        <div class="col-sm-3"><input type="number" min="0" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="loaStartKm" placeholder="0" /></div>
                                        <div class="col-sm-3"><input type="number" min="1" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="loaMaxKm" placeholder="45000" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Seuil d'alerte (± %)}}</label>
                                        <div class="col-sm-3"><input type="number" min="1" max="100" step="0.5" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="loaAlertThresholdPct" placeholder="10" /></div>
                                        <span class="help-block col-sm-4">{{Déclenche `loaAlert = 1` + `loaAlertMessage` en sur ou sous-utilisation.}}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Onglet Commandes -->
            <div role="tabpanel" class="tab-pane" id="commandtab">
                <a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a>
                <br><br>
                <div class="table-responsive">
                    <table id="table_cmd" class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th class="hidden-xs" style="width:60px;">ID</th>
                                <th style="min-width:200px;">{{Nom}}</th>
                                <th>{{Type}}</th>
                                <th>{{LogicalId}}</th>
                                <th>{{Paramètres}}</th>
                                <th style="min-width:220px;">{{Options}}</th>
                                <th>{{État}}</th>
                                <th style="width:150px;">{{Actions}}</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- Onglet Mode live -->
            <div role="tabpanel" class="tab-pane" style="padding:1em;" id="livetab">
                <p><i class="fas fa-info-circle"></i> {{Le mode live accélère le rafraîchissement quand le véhicule roule (à déclencher via scénario ou raccourci téléphone).}}</p>
                <p><strong>{{URL démarrage}} :</strong> <code><?php echo htmlspecialchars($baseUrl); ?>/plugins/khgev/core/api/khgev.php?apikey=<?php echo htmlspecialchars($apiKey); ?>&amp;vin=<span class="khgev_live_vin">VIN</span>&amp;action=liveStart</code></p>
                <p><strong>{{URL arrêt}} :</strong> <code><?php echo htmlspecialchars($baseUrl); ?>/plugins/khgev/core/api/khgev.php?apikey=<?php echo htmlspecialchars($apiKey); ?>&amp;vin=<span class="khgev_live_vin">VIN</span>&amp;action=liveStop</code></p>
            </div>
        </div>
    </div>
</div>

<?php include_file('desktop', 'khgev', 'js', 'khgev'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
