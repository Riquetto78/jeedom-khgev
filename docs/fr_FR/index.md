# Documentation — Plugin KHG EV (`khgev`)

## Installation

1. Installer le plugin depuis le Market Jeedom ou via une archive ZIP / dépôt Git.
2. Lancer l'installation des dépendances (création automatique d'un environnement Python isolé `resources/venv`, compatible Debian 12 PEP 668).
3. Dans la configuration du plugin : choisir la **Région**, la **Marque** (`Kia`, `Hyundai` ou `Genesis`), saisir l'**Email**, le **Mot de passe** et le **Code PIN**, puis cliquer sur **Tester et enregistrer la connexion**.
4. Sauvegarder la configuration et démarrer le démon.

## Configuration d'un véhicule

1. Cliquer sur **Ajouter**, nommer le véhicule et sélectionner son **VIN** dans la liste déroulante.
2. Régler les fréquences d'actualisation :
   - **Depuis le serveur (cache)** : `15` min par défaut (ne réveille pas la voiture).
   - **Depuis le véhicule (réveil)** : `0` (manuel) ou `360` min recommandé pour préserver la batterie 12V et éviter les quotas API `509`.
3. Utiliser l'onglet **Contrôle & Profils** pour paramétrer les profils **Hiver**, **Été**, la **Charge & Programmation** et le **Suivi LOA**.

## Suivi LOA (Location avec Option d'Achat)

Renseigner : date de début, date de fin, kilométrage initial, kilométrage maximum du contrat et seuil d'alerte (`± %`).
Le plugin met à jour localement (sans appel API) :
- `loaExpectedKm`, `loaDeltaKm`, `loaDeltaPct`, `loaProjectedKm`, `loaRemainingKm`, `loaRemainingDays`
- `loaAlert` (`0` ou `1`) et `loaStatus` (`ok`, `over`, `under`) + `loaAlertMessage` utilisables directement dans un scénario Jeedom.
