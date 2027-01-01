# KHG EV — Plugin Jeedom pour Kia, Hyundai & Genesis

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/riquet78)

Plugin Jeedom **100 % Python 3 + PHP 8** basé sur [`hyundai-kia-connect-api`](https://github.com/Hyundai-Kia-Connect/hyundai_kia_connect_api) et l'authentification **OneApp / CCI Europe** (support natif des modèles **CCS2 / ccNC** : Kia EV3, EV4, EV6, EV9, Hyundai Ioniq 5/6, etc.).

## Fonctionnalités principales

- **Multi-marques** : Kia, Hyundai, Genesis (Europe, USA, Canada).
- **Authentification OneApp / CCI sécurisée** : aucun mot de passe, PIN ou jeton passé sur la ligne de commande ni écrit dans les logs.
- **Télémétrie complète** :
  - Batterie HV (`%`, `kWh` restants, capacité `kWh`, `SoH %`, tension, températures min/max/eau, mode hiver / préconditionnement), batterie 12V (`%`).
  - Charge : état branché/en charge, puissance instantanée (`kW`), courant AC, limites AC/DC, V2L, durées estimées, départs planifiés.
  - Énergie & consommation : moyennes (`kWh/100km`), total consommé/régénéré, et **répartition en % par poste** sur le dernier jour et sur 30 jours (*Conduite*, *Climatisation*, *Électronique*, *Entretien batterie*).
  - Confort & châssis : climatisation, dégivrage avant/arrière/rétros, volant chauffant, état des 4 sièges, 4 portes, 4 vitres, coffre, capot, pressions/alertes pneus, position GPS protégée contre les remises à zéro.
- **Panneau dédié « Contrôle & Profils »** :
  - Profil **Hiver** (température, dégivrages, volant, sièges) + action rapide `startClimateWinter`.
  - Profil **Été** (température fraîche, ventilation sièges) + action rapide `startClimateSummer`.
  - **Charge & Programmation** (limites AC/DC, courant AC, V2L, programmation heures creuses / départs).
  - **Suivi LOA** : calcul local du kilométrage théorique, écart en km et %, projection fin de contrat, drapeau binaire `loaAlert` (sur-utilisation **et** sous-utilisation) et `loaAlertMessage` exploitable en scénario Jeedom.
- **Cohabitation** : fonctionne en parallèle d'autres plugins (port démon par défaut `8095`).

## Soutenir le développement

Ce plugin est gratuit et open-source. Si vous l'appréciez et souhaitez soutenir sa maintenance : [M'offrir un café sur Ko-fi](https://ko-fi.com/riquet78).

## Licence

Publié sous **GPLv3** pour un usage communautaire gratuit (le code étant 100 % original et `hyundai-kia-connect-api` sous licence MIT, l'auteur conserve tous droits pour une éventuelle version commerciale privée sur le Market Jeedom).
