# Changelog — KHG EV (`khgev`)

## v1.0.2 (2026-12-31)
- Widget Dashboard : affichage de l'écart kilométrique LOA directement à côté du pourcentage dans le badge LOA.
- Images véhicule : ajout d'un cache-busting automatique (`?v=<filemtime>`) sur les images débranchée et branchée pour rafraîchir immédiatement le cache navigateur lors d'un remplacement d'image sous le même nom.

## v1.0.2 (2026-12-31)
- Lecture CCS2 (`Green.Reservation`) des horaires et jours programmés dans le véhicule : nouvelles commandes `firstDepartureTime`, `firstDepartureDays`, `secondDepartureTime`, `secondDepartureDays`, `offPeakStartTime` et `offPeakEndTime`.
- Remplacement du panneau de programmation constructeur par **Programmation de charge (Jeedom)** : 2 plages horaires (`Actif`, `Début`, `Fin`) indépendantes de l'application mobile, pilotées automatiquement par Jeedom (`cron()`).
- Widgets Dashboard & Mobile :
  - Retrait de la barre de répartition de consommation.
  - Affichage des horaires programmés (`HC` avec lune colorée + `Clim` avec jours) entre l'image du véhicule et la barre de batterie.
  - Affichage de la puissance de dernière charge AC (`lastAcChargePowerKw`) dès que le véhicule est branché (avec heure de fin estimée uniquement lorsqu'il est en charge).
  - Ajout de l'écart kilométrique (`± km`) à côté du pourcentage dans le badge LOA.
- Démon Python : suppression du warning `Vehicles already initialized` lors des appels `/vehicles` et des renouvellements horaires de jeton.
- Icône officielle du plugin avec coins arrondis transparents et amélioration de la mise en page de la configuration.

## v1.0.1 (2026-12-09)
- Widget Dashboard : image du véhicule doublée (`290px`) avec barre de charge proportionnelle (`20px`) et largeur minimale adaptée (`512px`).
- Widgets Dashboard & Mobile : la ligne puissance / heure estimée de fin de charge n'est désormais affichée que lorsque le véhicule est en charge (`charging = 1`).

## v1.0.0 (2026-12-08)
- Création initiale complète du plugin **KHG EV** (Kia / Hyundai / Genesis) basé sur Python 3 (`hyundai-kia-connect-api`) et authentification OneApp/CCI Europe.
- Démon Python isolé (`venv` via `packages.json` `post-install`) avec sécurité renforcée des identifiants et protection anti-quota (`509`/`429`).
- Exposition complète des commandes info & action (batterie, énergie kWh, décomposition consommation %, clim, sièges, vitres, ouvrants, pneus, charge, `lastAcChargePowerKw`, V2L, GPS).
- Onglet dédié **Contrôle & Profils** à 5 panneaux : Profil Hiver, Profil Été, Charge (Limites & V2L), Programmation (Heures creuses & Départs), Suivi LOA.
- Alertes LOA bidirectionnelles (`loaAlert`, `loaStatus`, `loaAlertMessage`).
- Widgets Dashboard et Mobile Jeedom v4 avec bandeau titre standard, barre de charge animée, heure de fin de charge estimée, tuile Alertes par pictogrammes, et téléversement d'images personnalisées (débranchée / branchée).
