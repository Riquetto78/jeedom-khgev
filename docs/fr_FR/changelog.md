# Changelog — KHG EV (`khgev`)

## v1.0.0 (2026-12-07)
- Création initiale complète du plugin **KHG EV** (Kia / Hyundai / Genesis) basé sur Python 3 (`hyundai-kia-connect-api`) et authentification OneApp/CCI Europe.
- Démon Python isolé (`venv`) avec sécurité renforcée des identifiants et protection anti-quota (`509`/`429`).
- Exposition complète des commandes info & action (batterie, énergie kWh, décomposition consommation %, clim, sièges, vitres, ouvrants, pneus, charge, V2L, GPS).
- Onglet dédié **Contrôle & Profils** (Hiver, Été, Charge & Programmation, Suivi LOA).
- Alertes LOA bidirectionnelles (`loaAlert`, `loaStatus`, `loaAlertMessage`).
- Widgets Dashboard et Mobile Jeedom v4.
