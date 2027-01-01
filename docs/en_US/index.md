# Documentation — Jeedom Plugin **KHG EV** (`khgev`)

The **KHG EV** plugin lets you monitor and control **Kia**, **Hyundai**, and **Genesis** electric and plug-in hybrid vehicles in Jeedom (v4.4 / v4.6+). Compatible with CCS2 / ccNC models: Kia EV3, EV4, EV6, EV9, Hyundai Ioniq 5/6, etc.

---

## 1. Plugin Installation & Configuration

1. Install the plugin from the Jeedom Market.
2. Run **Install Dependencies**.
3. In the plugin configuration (**Plugins → Communication → KHG EV**):
   - **Region**: `Europe` (`EU`), `USA` (`US`), or `Canada` (`CA`).
   - **Brand**: `Kia`, `Hyundai`, or `Genesis`.
   - **Connected account email**, **Password**, and **PIN code**.
   - Click **Test and save connection**, then **Save**.
   - **Python daemon port**: `8095` by default (range `1024–65535`). Only change it in case of a port conflict with another plugin or service on your Jeedom host.
   - **Max vehicle wake-up quota / day**: `10` by default (protects the 12V battery and Kia/Hyundai API rate limits).
4. Start the **Local** daemon.

---

## 2. Vehicle Configuration & Tabs

In **Plugins → Communication → KHG EV**, add a device and configure it across its 4 tabs:

### "Equipment" Tab
- **Vehicle (VIN)**: select the vehicle retrieved from your account.
- **Image (unplugged) & Image (plugged)**: pick an existing image or click **Upload** (`.png`, `.jpg`, `.webp`, `.svg`, automatically resized to max `640 px`). By default, the plugged image automatically falls back to `*_branchee.*` if present.
- **Server cache frequency** (`15` min by default): polls the cloud cache without waking up the vehicle (**no 12V battery drain**).
- **Vehicle wake-up frequency** (`0` by default = manual): polls the car directly (use sparingly, e.g. `360` min max).
- **Live mode frequency** (`3` min by default): active only when live mode is enabled.

### "Control & Profiles" Tab (5 panels)
Panels organized by function:
- **Winter Profile**: target temperature, duration, windshield defrost, rear window/mirrors defrost, heated steering wheel, 4 seat levels (`0–3`). Save, then click **Start Winter Profile** (or use the `startClimateWinter` action command).
- **Summer Profile**: cool temperature, duration, 4 seat ventilation levels. Save, then click **Start Summer Profile** (or `startClimateSummer`).
- **Charging (Limits & V2L)**: AC/DC limits (`50–100 %`), AC charging current (`100 %`, `90 %`, `60 %`), V2L limit (`20–80 %`) + **Apply** button.
- **Charge Scheduling (Jeedom)**: 2 time slots independent of the mobile app (`Slot 1` & `Slot 2`: `Active` checkbox, start time, end time). Jeedom automatically sends *Start charging* at the start time (if plugged in) and *Stop charging* at the end time.
- **Lease (LOA) Tracking**: enable toggle, contract start/end dates, initial mileage, max mileage, alert threshold (`± %`). Computed locally on every odometer update (**0 API calls**) and displayed in the widget's LOA badge (`± %` and `km` delta).

### "Live Mode" Tab
Provides HTTP URLs (`liveStart` / `liveStop`) that can be called from a Jeedom scenario or smartphone shortcut (e.g. car Bluetooth connection) to temporarily speed up updates during a trip.

---

## 3. Jeedom Commands Reference

### Battery & Energy
| LogicalId | Description | Type / Unit |
| :--- | :--- | :---: |
| `batteryChargeHV` | High-voltage battery state of charge (user SoC). | `numeric` (%) |
| `batteryRemainKwh` | Remaining net energy in the HV battery. | `numeric` (kWh) |
| `batteryCapacityKwh` | Total gross HV battery capacity. | `numeric` (kWh) |
| `batterySoH` | Battery State of Health. | `numeric` (%) |
| `batteryVoltage` | Instantaneous HV battery pack voltage. | `numeric` (V) |
| `batteryTempMin` / `Max` | Minimum and maximum cell temperatures. | `numeric` (°C) |
| `batteryWaterTemp` | Battery coolant temperature. | `numeric` (°C) |
| `batteryWinterMode` | Indicates whether winter mode / cold-weather preheating is enabled. | `binary` |
| `batteryPrecondition` | Indicates whether battery preconditioning is active. | `binary` |
| `batteryHeating` | Indicates whether the battery heater is currently running. | `binary` |
| `batteryCharge12v` | Auxiliary 12V battery charge level. | `numeric` (%) |

### Charging & V2L
| LogicalId | Description | Type / Unit |
| :--- | :--- | :---: |
| `charging` | `1` if charging is currently in progress. | `binary` |
| `pluged` | `1` if a charging cable is connected. | `binary` |
| `realTimePowerKw` | Instantaneous charging (or V2L discharge) power. | `numeric` (kW) |
| `lastAcChargePowerKw` | Last recorded AC charging power (≤ 22.5 kW). | `numeric` (kW) |
| `chargingCurrentLevel` | AC current setting (`1` = 100%, `2` = 90%, `3` = 60%). | `numeric` |
| `chargeLimitAC` / `DC` | Target charge limit for AC and DC fast charging. | `numeric` (%) |
| `v2lLimit` | Minimum battery threshold for V2L power output. | `numeric` (%) |
| `estimatedCurrentChargeDuration` | Remaining time for the current charge session up to the limit. | `numeric` (min) |
| `estimatedStationChargeDuration` | Estimated time on an AC charging station up to the AC limit. | `numeric` (min) |
| `estimatedFastChargeDuration` | Estimated time on a DC fast charger up to the DC limit. | `numeric` (min) |
| `estimatedPortableChargeDuration` | Estimated time on a standard household outlet up to the AC limit. | `numeric` (min) |
| `chargePortOpen` | Charge port flap open state. | `binary` |
| `firstDepartureEnabled` / `secondDepartureEnabled` | Indicates whether scheduled departures 1 / 2 are enabled. | `binary` |
| `firstDepartureTime` / `secondDepartureTime` | Scheduled departure times (climate) read from the vehicle. | `string` (`HH:MM`) |
| `firstDepartureDays` / `secondDepartureDays` | Active days for scheduled departures. | `string` |
| `offPeakEnabled` | Indicates whether off-peak charging is enabled. | `binary` |
| `offPeakStartTime` / `offPeakEndTime` | Off-peak time window configured in the vehicle. | `string` (`HH:MM`) |

### Driving, Consumption & Breakdown (%)
| LogicalId | Description | Type / Unit |
| :--- | :--- | :---: |
| `odometer` | Total vehicle mileage. | `numeric` (km) |
| `rangeEV` / `totalRange` / `rangeGas` | Estimated remaining electric / total / fuel range. | `numeric` (km) |
| `onTheRoad` | `1` if ignition / engine is on. | `binary` |
| `powerConsumption30d` | 30-day rolling average consumption. | `numeric` (kWh/100km) |
| `totalPowerConsumedWh` / `totalPowerRegeneratedWh` | Total energy consumed and regenerated over 30 days. | `numeric` (Wh) |
| `consumptionDrive` / `AfterCharge` / `Accumulated` | Dashboard consumption averages (CCS2). | `numeric` (kWh/100km) |
| `energyLastDate` | Date of the last recorded driving day. | `string` |
| `energyLastDistance` / `TotalWh` / `RegenWh` | Distance, energy consumed, and energy regenerated on the last day. | `numeric` |
| `energyLastPctDriving` / `Climate` / `Electronics` / `BatteryCare` | Last-day consumption breakdown (%). | `numeric` (%) |
| `energy30dPctDriving` / `Climate` / `Electronics` / `BatteryCare` | 30-day cumulative consumption breakdown (%). | `numeric` (%) |

### Climate, Chassis, Location & Lease (LOA) Tracking
| LogicalId | Description | Type / Unit |
| :--- | :--- | :---: |
| `climateActive` / `temperatureSetpoint` | Climate control state and target temperature. | `binary` / `numeric` (°C) |
| `defrost` / `rearWindowHeat` / `sideMirrorHeat` / `steeringwheelHeat` | Front defrost, rear window, mirrors, and heated steering wheel state. | `binary` |
| `seatFrontLeft` / `Right` / `RearLeft` / `Right` | Heating/ventilation level for each seat. | `string` |
| `locked` / `hoodOpen` / `trunkOpen` | Lock state, hood, and trunk state. | `binary` |
| `frontLeftOpen` / `Right` / `backLeft` / `Right` | Open state of all 4 doors. | `binary` |
| `windowFrontLeftOpen` / `Right` / `backLeft` / `Right` | Open state of all 4 windows. | `binary` |
| `allTirePressureWarningLamp` (+ per wheel) | Global and per-wheel tire pressure warning indicators. | `binary` |
| `washerFluidWarning` / `brakeFluidWarning` / `smartKeyBatteryWarning` | Maintenance alerts (washer fluid, brake fluid, smart key battery). | `binary` |
| `valetModeActive` | Valet mode active state. | `binary` |
| `lat` / `long` | Last known valid GPS coordinates. | `numeric` |
| `lastCommunication` | Timestamp of the last vehicle update. | `string` |
| `loaExpectedKm` / `loaDeltaKm` / `loaDeltaPct` | Expected contract mileage, km delta, and % delta. | `numeric` |
| `loaProjectedKm` / `loaRemainingKm` / `loaRemainingDays` | End-of-contract projection, remaining km, and remaining days. | `numeric` |
| `loaAlert` / `loaStatus` / `loaAlertMessage` | `1` if `|delta %| > threshold` (`over` / `under` / `ok`) + ready-to-use message. | `binary` / `string` |

### Available Actions
| LogicalId | Description | Type |
| :--- | :--- | :---: |
| `refresh` / `refreshForce` | Poll cloud cache or wake up the vehicle (counts toward daily quota). | `other` |
| `lock` / `unlock` | Lock or unlock the doors. | `other` |
| `startCharging` / `stopCharging` | Start or stop the current charging session. | `other` |
| `openChargePort` / `closeChargePort` | Open or close the motorized charge port. | `other` |
| `startClimateWinter` / `startClimateSummer` | Start climate control using the profile configured in *Control & Profiles*. | `other` |
| `stopClimate` | Turn off remote climate control. | `other` |
| `setChargeLimitAC` / `DC` / `setV2lLimit` | Set AC/DC charge limits (`50–100 %`) or V2L limit (`20–80 %`). | `slider` (%) |
| `hazardLights` | Flash hazard lights (vehicle finder). | `other` |
| `liveStart` / `liveStop` | Enable or disable fast polling during trips. | `other` |

---

## About Development

The code of this plugin is AI-generated under the supervision of the author.

## Support Development

This plugin is free and open-source. If you enjoy it and would like to support its maintenance and future updates:

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/riquet78)
