# Documentation — Plugin Jeedom **KHG EV** (`khgev`)

Le plugin **KHG EV** permet de superviser et piloter les véhicules électriques et hybrides rechargeables **Kia**, **Hyundai** et **Genesis** dans Jeedom (v4.4 / v4.6+), grâce à un démon Python isolé utilisant [`hyundai-kia-connect-api`](https://github.com/Hyundai-Kia-Connect/hyundai_kia_connect_api) et l'authentification **OneApp / CCI Europe** (compatible CCS2 / ccNC : Kia EV3, EV4, EV6, EV9, Hyundai Ioniq 5/6, etc.).

---

## 1. Installation & Configuration du plugin

1. Installer le plugin depuis le Market Jeedom ou via archive ZIP.
2. Lancer **Installation des dépendances** (crée un environnement Python `venv` isolé dans `resources/venv/`, compatible Debian 12 PEP 668).
3. Dans la configuration du plugin (**Plugins → Communication → KHG EV**) :
   - **Région** : `Europe` (`EU`), `USA` (`US`) ou `Canada` (`CA`).
   - **Marque** : `Kia`, `Hyundai` ou `Genesis`.
   - **Email du compte connecté**, **Mot de passe** et **Code PIN**.
   - Cliquer sur **Tester et enregistrer la connexion** puis **Sauvegarder**.
   - **Port du démon Python** : `8095` par défaut (modifiable si besoin).
   - **Quota max de réveils véhicule / jour** : `10` par défaut (protège la batterie 12V et les quotas API Kia/Hyundai).
4. Démarrer le démon **Local**.

---

## 2. Configuration d'un véhicule & Onglets

Dans **Plugins → Communication → KHG EV**, ajouter un équipement puis le configurer via ses 4 onglets :

### Onglet « Équipement »
- **Véhicule (VIN)** : sélectionner le véhicule remonté par le compte.
- **Image (débranchée) & Image (branchée)** : choisir une image existante ou cliquer sur **Téléverser** (`.png`, `.jpg`, `.webp`, `.svg`, redimensionnement automatique max `640 px`). Par défaut, l'image branchée bascule automatiquement sur `*_branchee.*` si elle existe.
- **Fréquence cache serveur** (`15` min par défaut) : interroge le cache cloud sans réveiller le véhicule (**pas de sollicitation de la batterie 12V**).
- **Fréquence réveil véhicule** (`0` par défaut = manuel) : interroge directement la voiture (utiliser avec modération, ex. `360` min max).
- **Fréquence mode live** (`3` min par défaut) : fréquence active uniquement quand le mode live est déclenché.

### Onglet « Contrôle & Profils » (5 panneaux)
Panneau ordonné par fonction :
- **Profil Hiver** : température cible, durée, dégivrage pare-brise, lunette/rétros, volant chauffant, niveaux des 4 sièges (`0–3`). Sauvegarder puis cliquer sur **Lancer profil Hiver** (ou utiliser la commande action `startClimateWinter`).
- **Profil Été** : température fraîche, durée, ventilation des 4 sièges. Sauvegarder puis cliquer sur **Lancer profil Été** (ou `startClimateSummer`).
- **Charge (Limites & V2L)** : limites AC/DC (`50–100 %`), courant de charge AC (`100 %`, `90 %`, `60 %`), limite V2L (`20–80 %`) + bouton **Appliquer**.
- **Programmation (Heures creuses & Départs)** : activation charge programmée, *Heures creuses uniquement* (ne charge que dans la plage définie si coché, sinon peut démarrer plus tôt pour atteindre la limite à temps), plages heures creuses, départs 1 & 2, climatisation au départ + bouton **Envoyer à la voiture**.
- **Suivi LOA** : activation, dates début/fin de contrat, kilométrage initial, kilométrage maximum, seuil d'alerte (`± %`). Calculé localement à chaque mise à jour de l'odomètre (**0 appel API**).

### Onglet « Mode live »
Fournit les URLs HTTP (`liveStart` / `liveStop`) à appeler depuis un scénario ou un raccourci smartphone (ex. connexion Bluetooth voiture) pour accélérer temporairement les remontées pendant un trajet.

---

## 3. Lecture du Widget

- **Badges en haut** : état du verrouillage (`Verrouillée` / `Ouverte`), badge prise (`En charge` vert / `Branchée` bleu / masqué si débranchée), et badge **LOA** (vert si OK, rouge bordeaux si dépassement du seuil `± %`).
- **Sous la barre batterie verte** (animée pendant la charge) :
  - `%` batterie HV et énergie restante (`kWh`).
  - Puissance & heure estimée de fin de charge<sup>\*</sup> :
    - **En cours de charge** (`charging = 1`) : puissance instantanée en `kW` et heure estimée de fin (`Fin HHhMM*`).
    - **À l'arrêt** (`charging = 0`) : vitesse de la dernière charge AC mémorisée et heure estimée de fin (`Fin ~HHhMM*`) sur borne AC pour atteindre la **Limite AC<sup>\*</sup>** configurée.
  - **SoH** (état de santé de la batterie en `%`).
- **Tuile Alertes** : 5 pictogrammes (ouvrants, pression pneus, lave-glace, liquide de frein, pile clé), grisés quand OK et orange en cas d'alerte.
- **Barre de répartition énergétique** : pourcentages *Conduite*, *Clim*, *Électronique* et *Entretien batterie* du dernier jour enregistré.

---

## 4. Référence des commandes Jeedom

### Batterie & Énergie
| LogicalId | Nom Jeedom | Type / Unité | Description succincte |
| :--- | :--- | :---: | :--- |
| `batteryChargeHV` | batterie HV | `numeric` (%) | Niveau de charge de la batterie haute tension (SoC utilisateur). |
| `batteryRemainKwh` | énergie batterie restante | `numeric` (kWh) | Énergie nette disponible restante dans la batterie HV. |
| `batteryCapacityKwh` | capacité batterie | `numeric` (kWh) | Capacité totale brute de la batterie HV. |
| `batterySoH` | santé batterie SoH | `numeric` (%) | État de santé de la batterie (*State of Health*). |
| `batteryVoltage` | tension batterie HV | `numeric` (V) | Tension instantanée du pack batterie HV. |
| `batteryTempMin` / `Max` | température batterie min / max | `numeric` (°C) | Températures minimale et maximale des cellules. |
| `batteryWaterTemp` | température liquide batterie | `numeric` (°C) | Température du circuit de refroidissement batterie. |
| `batteryWinterMode` | mode hiver batterie | `binary` | Indique si le mode hiver / préchauffage batterie par temps froid est activé. |
| `batteryPrecondition` | préconditionnement batterie | `binary` | Indique si le préconditionnement batterie est actif. |
| `batteryHeating` | chauffage batterie actif | `binary` | Indique si le réchauffeur batterie est actuellement en chauffe. |
| `batteryCharge12v` | batterie 12V | `numeric` (%) | Niveau de charge de la batterie auxiliaire 12V. |

### Charge & V2L
| LogicalId | Nom Jeedom | Type / Unité | Description succincte |
| :--- | :--- | :---: | :--- |
| `charging` | en charge | `binary` | `1` si une recharge est actuellement en cours. |
| `pluged` | branchée | `binary` | `1` si un câble de charge est branché. |
| `realTimePowerKw` | puissance charge | `numeric` (kW) | Puissance instantanée de charge (ou décharge V2L). |
| `lastAcChargePowerKw` | puissance dernière charge AC | `numeric` (kW) | Dernière puissance de charge AC (≤ 22,5 kW) mémorisée. |
| `chargingCurrentLevel` | niveau courant AC | `numeric` | Réglage courant AC (`1` = 100%, `2` = 90%, `3` = 60%). |
| `chargeLimitAC` / `DC` | limite charge AC / DC | `numeric` (%) | Limite de charge cible en AC et en DC rapide. |
| `v2lLimit` | limite V2L | `numeric` (%) | Seuil minimal de batterie pour l'alimentation V2L. |
| `estimatedCurrentChargeDuration` | durée charge actuelle | `numeric` (min) | Temps restant de la charge en cours jusqu'à la limite. |
| `estimatedStationChargeDuration` | durée charge borne | `numeric` (min) | Temps estimé sur borne AC jusqu'à la limite AC. |
| `estimatedFastChargeDuration` | durée charge rapide | `numeric` (min) | Temps estimé sur borne rapide DC jusqu'à la limite DC. |
| `estimatedPortableChargeDuration` | durée charge prise | `numeric` (min) | Temps estimé sur prise domestique jusqu'à la limite AC. |
| `chargePortOpen` | trappe de charge ouverte | `binary` | État d'ouverture de la trappe de charge. |
| `firstDepartureEnabled` / `secondDepartureEnabled` | départ 1 / 2 actif | `binary` | Indique si les départs programmés sont activés. |
| `offPeakEnabled` | heures creuses actives | `binary` | Indique si la charge en heures creuses est activée. |

### Conduite, Consommation & Répartition (%)
| LogicalId | Nom Jeedom | Type / Unité | Description succincte |
| :--- | :--- | :---: | :--- |
| `odometer` | odomètre | `numeric` (km) | Kilométrage total du véhicule. |
| `rangeEV` / `totalRange` / `rangeGas` | autonomie électrique / totale / carburant | `numeric` (km) | Autonomies estimées restantes. |
| `onTheRoad` | en route (contact) | `binary` | `1` si le contact / moteur est actif. |
| `powerConsumption30d` | conso moyenne 30j | `numeric` (kWh/100km) | Consommation moyenne glissante sur 30 jours. |
| `totalPowerConsumedWh` / `totalPowerRegeneratedWh` | énergie totale consommée / régénérée 30j | `numeric` (Wh) | Cumul consommé et régénéré sur 30 jours. |
| `consumptionDrive` / `AfterCharge` / `Accumulated` | conso trajet / depuis recharge / cumulée | `numeric` (kWh/100km) | Moyennes de consommation tableau de bord (CCS2). |
| `energyLastDate` | date dernière conso | `string` | Date du dernier jour d'activité enregistré. |
| `energyLastDistance` / `TotalWh` / `RegenWh` | distance / énergie / régénérée dernier jour | `numeric` | Bilan kilométrique et énergétique du dernier jour. |
| `energyLastPctDriving` / `Climate` / `Electronics` / `BatteryCare` | part conduite / clim / électronique / batterie (dernier jour) | `numeric` (%) | Répartition en % de la consommation du dernier jour. |
| `energy30dPctDriving` / `Climate` / `Electronics` / `BatteryCare` | part conduite / clim / électronique / batterie (30j) | `numeric` (%) | Répartition en % de la consommation cumulée sur 30 jours. |

### Climatisation, Châssis, Position & Suivi LOA
| LogicalId | Nom Jeedom | Type / Unité | Description succincte |
| :--- | :--- | :---: | :--- |
| `climateActive` / `temperatureSetpoint` | climatisation active / température clim | `binary` / `numeric` (°C) | État de la climatisation et température de consigne. |
| `defrost` / `rearWindowHeat` / `sideMirrorHeat` / `steeringwheelHeat` | dégivrages & volant | `binary` | État dégivrage avant, lunette arrière, rétros, volant chauffant. |
| `seatFrontLeft` / `Right` / `RearLeft` / `Right` | siège avant/arrière G/D | `string` | Niveau chauffage/ventilation de chaque siège. |
| `locked` / `hoodOpen` / `trunkOpen` | verrouillée / capot / coffre | `binary` | État de verrouillage et ouvrants principaux. |
| `frontLeftOpen` / `Right` / `backLeft` / `Right` | porte avant/arrière G/D | `binary` | État d'ouverture des 4 portes. |
| `windowFrontLeftOpen` / `Right` / `backLeft` / `Right` | vitre avant/arrière G/D | `binary` | État d'ouverture des 4 vitres. |
| `allTirePressureWarningLamp` (+ par roue) | alerte pression pneus | `binary` | Témoin d'alerte pression pneus global et par roue. |
| `washerFluidWarning` / `brakeFluidWarning` / `smartKeyBatteryWarning` | alertes entretien | `binary` | Alertes lave-glace, liquide de frein et pile de clé. |
| `valetModeActive` | mode voiturier actif | `binary` | État du mode voiturier. |
| `lat` / `long` | latitude / longitude | `numeric` | Dernière position GPS valide connue. |
| `lastCommunication` | dernière mise à jour véhicule | `string` | Horodatage de la dernière remontée véhicule. |
| `loaExpectedKm` / `loaDeltaKm` / `loaDeltaPct` | LOA théorique / écart km / écart % | `numeric` | Comparatif entre le km réel et la courbe linéaire du contrat. |
| `loaProjectedKm` / `loaRemainingKm` / `loaRemainingDays` | LOA projection / km restants / jours restants | `numeric` | Estimation de fin de contrat et marge restante. |
| `loaAlert` / `loaStatus` / `loaAlertMessage` | LOA alerte / statut / message | `binary` / `string` | `1` si `|écart %| > seuil` (`over` / `under` / `ok`) + texte prêt pour scénario. |

### Actions disponibles
| LogicalId | Nom Jeedom | Type | Description succincte |
| :--- | :--- | :---: | :--- |
| `refresh` / `refreshForce` | rafraîchir (cache / réveil) | `other` | Lit le cache serveur ou réveille le véhicule (comptabilisé dans le quota/jour). |
| `lock` / `unlock` | verrouiller / déverrouiller | `other` | Verrouille ou déverrouille les portes. |
| `startCharging` / `stopCharging` | démarrer / arrêter la charge | `other` | Lance ou stoppe la recharge en cours. |
| `openChargePort` / `closeChargePort` | ouvrir / fermer trappe | `other` | Ouvre ou ferme la trappe de charge motorisée. |
| `startClimateWinter` / `startClimateSummer` | lancer profil Hiver / Été | `other` | Démarre la climatisation avec le profil configuré dans *Contrôle & Profils*. |
| `stopClimate` | arrêter la climatisation | `other` | Coupe la climatisation à distance. |
| `setChargeLimitAC` / `DC` / `setV2lLimit` | définir limite AC / DC / V2L | `slider` (%) | Modifie les limites de charge AC/DC (`50–100 %`) ou V2L (`20–80 %`). |
| `hazardLights` | allumer feux de détresse | `other` | Fait clignoter les feux de détresse (repérage). |
| `liveStart` / `liveStop` | activer / désactiver mode live | `other` | Active ou coupe l'actualisation rapide pendant les trajets. |

---

## 5. Exemple de scénario Jeedom (Alerte LOA)

- **Déclencheur** : `#[Véhicule][EV4][LOA alerte]# == 1`
- **Action** : envoyer une notification (Telegram, Mail, Push, etc.) avec le message :
  `#[Véhicule][EV4][LOA message alerte]# (Projection : #[Véhicule][EV4][LOA projection fin contrat]# km)`
