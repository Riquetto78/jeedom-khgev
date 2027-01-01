# Changelog — KHG EV (`khgev`)

## v1.0.2 (2026-12-31)
- CCS2 (`Green.Reservation`) reading of scheduled departure times and off-peak hours configured in the vehicle: new commands `firstDepartureTime`, `firstDepartureDays`, `secondDepartureTime`, `secondDepartureDays`, `offPeakStartTime` and `offPeakEndTime`.
- Replaced the OEM schedule panel with **Charge Scheduling (Jeedom)**: 2 independent time slots (`Active`, `Start`, `End`) managed automatically by Jeedom (`cron()`), independent of the mobile app.
- Dashboard & Mobile Widgets:
  - Removed the consumption breakdown bar.
  - Added display of scheduled times (`HC` with colored moon + `Clim` with days) between the vehicle image and the battery bar.
  - Display of the last AC charge power (`lastAcChargePowerKw`) whenever the vehicle is plugged in (with estimated end time shown only while actively charging).
  - Added mileage delta (`± km`) directly next to the percentage in the lease (LOA) badge.
- Vehicle images: added automatic cache-busting (`?v=<filemtime>`) on unplugged and plugged images so browser cache refreshes immediately when replacing an image under the same filename.
- Python daemon: suppressed `Vehicles already initialized` warning during `/vehicles` calls and hourly token renewals.
- Official plugin icon with transparent rounded corners and improved configuration layout.

## v1.0.1 (2026-12-09)
- Dashboard Widget: doubled vehicle image size (`290px`) with proportional charge bar (`20px`) and adjusted minimum width (`512px`).
- Dashboard & Mobile Widgets: power / estimated charge completion time line is now displayed only while the vehicle is actively charging (`charging = 1`).

## v1.0.0 (2026-12-08)
- Initial full release of the **KHG EV** plugin (Kia / Hyundai / Genesis) based on Python 3 (`hyundai-kia-connect-api`) and Europe OneApp/CCI authentication.
- Isolated Python daemon (`venv` via `packages.json` `post-install`) with hardened credential handling and anti-quota protection (`509`/`429`).
- Full exposure of info & action commands (battery, kWh energy, consumption breakdown %, climate, seats, windows, doors, tires, charging, `lastAcChargePowerKw`, V2L, GPS).
- Dedicated **Control & Profiles** tab with 5 panels: Winter Profile, Summer Profile, Charging (Limits & V2L), Scheduling (Off-peak & Departures), Lease (LOA) Tracking.
- Bidirectional lease alerts (`loaAlert`, `loaStatus`, `loaAlertMessage`).
- Jeedom v4 Dashboard and Mobile widgets with standard title bar, animated charge bar, estimated charge end time, icon-based Alerts tile, and custom vehicle image upload (unplugged / plugged).
