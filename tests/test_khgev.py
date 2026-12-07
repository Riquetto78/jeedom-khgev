"""Unit tests for KHG EV daemon modules (serializer & cci_auth)."""

import datetime as dt
import os
import sys
import types
import unittest
from pathlib import Path

DAEMON_DIR = Path(__file__).resolve().parents[1] / "resources" / "khgev_daemon"
sys.path.insert(0, str(DAEMON_DIR))

from serializer import serialize_energy_breakdown, serialize_vehicle_state  # noqa: E402
from cci_auth import build_fp_headers, get_brand_config, parse_ccs_expiry  # noqa: E402


class TestSerializer(unittest.TestCase):
    def test_energy_breakdown_latest_and_30d(self):
        stats = [
            types.SimpleNamespace(
                date=dt.datetime(2026, 12, 4, 0, 0),
                total_consumed=1000,
                engine_consumption=600,
                climate_consumption=200,
                onboard_electronics_consumption=150,
                battery_care_consumption=50,
                regenerated_energy=300,
                distance=10.0,
            ),
            types.SimpleNamespace(
                date=dt.datetime(2026, 12, 5, 0, 0),
                total_consumed=2000,
                engine_consumption=1000,
                climate_consumption=800,
                onboard_electronics_consumption=200,
                battery_care_consumption=0,
                regenerated_energy=500,
                distance=12.0,
            ),
        ]
        res = serialize_energy_breakdown(stats)
        self.assertEqual(res["latest_day"]["date"], "2026-12-05")
        self.assertEqual(res["latest_day"]["driving_pct"], 50.0)
        self.assertEqual(res["latest_day"]["climate_pct"], 40.0)
        self.assertEqual(res["latest_day"]["electronics_pct"], 10.0)
        self.assertEqual(res["latest_day"]["battery_care_pct"], 0.0)

        self.assertEqual(res["cumulated_30d"]["days_count"], 2)
        self.assertEqual(res["cumulated_30d"]["total_wh"], 3000.0)
        self.assertEqual(res["cumulated_30d"]["driving_pct"], 53.3)
        self.assertEqual(res["cumulated_30d"]["climate_pct"], 33.3)
        self.assertEqual(res["cumulated_30d"]["electronics_pct"], 11.7)
        self.assertEqual(res["cumulated_30d"]["battery_care_pct"], 1.7)

    def test_energy_breakdown_empty_and_zero_total(self):
        self.assertEqual(
            serialize_energy_breakdown([]), {"latest_day": None, "cumulated_30d": None}
        )
        zero_stat = [
            types.SimpleNamespace(
                date=dt.datetime(2026, 12, 5, 0, 0),
                total_consumed=0,
                engine_consumption=0,
                climate_consumption=0,
                onboard_electronics_consumption=0,
                battery_care_consumption=0,
                regenerated_energy=0,
                distance=0,
            )
        ]
        res = serialize_energy_breakdown(zero_stat)
        self.assertEqual(res["latest_day"]["driving_pct"], 0.0)

    def test_serialize_vehicle_state_conversions(self):
        v = types.SimpleNamespace(
            id="id-1",
            VIN="U5YTEST",
            name="EV4",
            model="EV4",
            year=None,
            registration_date=None,
            engine_type=types.SimpleNamespace(name="EV"),
            ccu_ccs2_protocol_support=1,
            ev_battery_percentage=80,
            ev_battery_remain=219168,
            ev_battery_capacity=293040,
            ev_battery_soh_percentage=100,
            ev_battery_pack_voltage=378.2,
            ev_battery_temperature_min=3,
            ev_battery_temperature_max=4,
            ev_battery_water_temperature=3,
            ev_battery_winter_mode=True,
            ev_battery_precondition_enabled=True,
            ev_battery_heating_state=False,
            car_battery_percentage=90,
            ev_battery_is_charging=False,
            ev_battery_is_plugged_in=1,
            ev_charging_power=0,
            ev_charging_current=1,
            ev_charge_limits_ac=80,
            ev_charge_limits_dc=80,
            ev_target_range_charge_AC=510,
            ev_target_range_charge_DC=510,
            ev_v2l_discharge_limit=20,
            ev_estimated_current_charge_duration=0,
            ev_estimated_fast_charge_duration=0,
            ev_estimated_station_charge_duration=0,
            ev_estimated_portable_charge_duration=0,
            ev_charge_port_door_is_open=False,
            ev_first_departure_enabled=True,
            ev_first_departure_time=None,
            ev_second_departure_enabled=False,
            ev_second_departure_time=None,
            ev_off_peak_charge_only_enabled=None,
            ev_off_peak_start_time=None,
            ev_off_peak_end_time=None,
            odometer=326.3,
            odometer_unit="km",
            ev_driving_range=510.0,
            total_driving_range=510.0,
            fuel_driving_range=None,
            fuel_level=0,
            engine_is_running=0,
            power_consumption_30d=134,
            total_power_consumed=42845,
            total_power_regenerated=15989,
            daily_stats=[],
            data={
                "vehicleStatus": {
                    "Drivetrain": {
                        "FuelSystem": {
                            "AverageFuelEconomy": {
                                "Drive": 23.5,
                                "AfterRefuel": 19.2,
                                "Accumulated": 16.5,
                            }
                        }
                    }
                }
            },
            air_control_is_on=0,
            air_temperature=None,
            defrost_is_on=False,
            back_window_heater_is_on=False,
            side_mirror_heater_is_on=None,
            steering_wheel_heater_is_on=False,
            front_left_seat_status="Off",
            front_right_seat_status="Off",
            rear_left_seat_status="Off",
            rear_right_seat_status="Off",
            is_locked=True,
            hood_is_open=0,
            trunk_is_open=0,
            front_left_door_is_open=0,
            front_right_door_is_open=0,
            back_left_door_is_open=0,
            back_right_door_is_open=0,
            front_left_window_is_open=0,
            front_right_window_is_open=0,
            back_left_window_is_open=0,
            back_right_window_is_open=0,
            sunroof_is_open=None,
            tire_pressure_all_warning_is_on=False,
            tire_pressure_front_left_warning_is_on=False,
            tire_pressure_front_right_warning_is_on=False,
            tire_pressure_rear_left_warning_is_on=False,
            tire_pressure_rear_right_warning_is_on=False,
            washer_fluid_warning_is_on=0,
            brake_fluid_warning_is_on=0,
            smart_key_battery_warning_is_on=False,
            valet_mode_active=None,
            supports_valet_mode=True,
            supports_window_control=True,
            location_latitude=48.795861,
            location_longitude=1.956891,
            location_last_updated_at=None,
            last_updated_at=dt.datetime(2026, 12, 6, 21, 9, 38),
        )
        state = serialize_vehicle_state(v)
        self.assertEqual(state["battery"]["remain_kwh"], 60.88)
        self.assertEqual(state["battery"]["capacity_kwh"], 81.4)
        self.assertEqual(state["driving"]["power_consumption_30d_kwh_100km"], 13.4)
        self.assertEqual(state["driving"]["consumption_drive"], 23.5)
        self.assertEqual(state["location"]["latitude"], 48.795861)


class TestCciAuthHelpers(unittest.TestCase):
    def test_fp_headers_and_expiry(self):
        cfg = get_brand_config("kia")
        self.assertIsNotNone(cfg)
        hdrs = build_fp_headers(cfg, "11111111-2222-3333-4444-555555555555", "fr", "{}")
        self.assertEqual(len(hdrs["X-Fingerprint"]), 64)
        self.assertEqual(hdrs["client-name"], "KiaEU")

        exp = parse_ccs_expiry(3600)
        self.assertGreater(exp, 1700000000)


if __name__ == "__main__":
    unittest.main()
