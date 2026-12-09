# Changelog — KHG EV (`khgev`)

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
