import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from fastapi.testclient import TestClient

from roadqa import api
from roadqa.db import connect


class FakeAdapter:
    def dataset(self, name):
        return {
            "task_attributes": {
                "categories": [
                    {"id": 1, "name": "traffic_light", "attributes": [], "link_attributes": []}
                ]
            }
        }

    def dataset_schema(self, name):
        return {
            "categories": [{"id": 1, "name": "traffic_light", "attributes": [], "link_attributes": []}],
            "category_count": 1,
        }

    def samples(self, dataset, **kwargs):
        return [{"uuid": "sample-1", "name": "sample"}]

    def label(self, sample_uuid, labelset):
        return {"attributes": {"frames": [
            {"annotations": [{"id": 7, "track_id": 7, "category_id": 1, "type": "polyline",
                              "points": [[0, 0, 0], [1, 0, 0]], "attributes": {}}]}
        ], "links": []}}

    @staticmethod
    def label_mapping(label):
        return label


class ApiTests(unittest.TestCase):
    def setUp(self):
        self.token = "test-" + "x" * 32
        self.engine_token = patch.dict(os.environ, {"ROADQA_ENGINE_TOKEN": self.token})
        self.engine_token.start()
        self.addCleanup(self.engine_token.stop)
        self.client = TestClient(api.app, headers={"Authorization": f"Bearer {self.token}"})

    def test_api_routes_require_a_bearer_token(self):
        unauthenticated = TestClient(api.app).get("/api/ruleset")
        self.assertEqual(unauthenticated.status_code, 401)

        invalid = TestClient(api.app, headers={"Authorization": "Bearer incorrect"}).get("/api/ruleset")
        self.assertEqual(invalid.status_code, 401)

    def test_protected_routes_fail_closed_without_server_token(self):
        with patch.dict(os.environ, {"ROADQA_ENGINE_TOKEN": ""}):
            response = self.client.get("/api/ruleset")
        self.assertEqual(response.status_code, 503)

    def test_config_status_is_authenticated_and_does_not_expose_secrets(self):
        response = self.client.get("/api/config/status")
        self.assertEqual(response.status_code, 200, response.text)
        body = response.json()
        self.assertTrue(body["ok"])
        self.assertTrue(body["engine_token_configured"])
        self.assertNotIn("SEGMENTS_API_KEY", body)
        self.assertNotIn("ROADQA_ENGINE_TOKEN", body)
        self.assertEqual(TestClient(api.app).get("/api/config/status").status_code, 401)

    def test_config_status_reads_segments_key_from_backend_environment(self):
        with patch.dict(os.environ, {"SEGMENTS_API_KEY": "test-segments-key"}):
            configured = self.client.get("/api/config/status")
        self.assertEqual(configured.status_code, 200, configured.text)
        self.assertTrue(configured.json()["segments_api_key_configured"])

        with patch.dict(os.environ, {"SEGMENTS_API_KEY": ""}):
            unconfigured = self.client.get("/api/config/status")
        self.assertEqual(unconfigured.status_code, 200, unconfigured.text)
        self.assertFalse(unconfigured.json()["segments_api_key_configured"])

    def test_config_status_does_not_treat_a_default_as_an_engine_token(self):
        with patch.dict(os.environ, {}, clear=True):
            status = api.config_status(None)
        self.assertFalse(status["engine_token_configured"])

    def test_validate_label_upload_endpoint(self):
        label = {"attributes": {"frames": [{"annotations": []}], "links": []}}
        response = self.client.post(
            "/api/validate-label",
            files={"label": ("label.json", json.dumps(label), "application/json")},
        )
        self.assertEqual(response.status_code, 200, response.text)
        report = response.json()
        self.assertEqual(report["dataset_schema_status"], "not_loaded")
        self.assertEqual(report["input"]["frames"], 1)
        self.assertEqual(report["verdict"], "NEEDS REVIEW")

    def test_segments_schema_endpoint_reads_dataset_categories(self):
        with patch("roadqa.api.SegmentsAdapter", FakeAdapter):
            response = self.client.get("/api/segments/schema", params={"dataset": "owner/data"})
        self.assertEqual(response.status_code, 200, response.text)
        self.assertEqual(response.json()["categories"][0]["id"], 1)
        self.assertEqual(response.json()["categories"][0]["name"], "traffic_light")

    def test_sample_list_endpoint(self):
        with patch("roadqa.api.SegmentsAdapter", FakeAdapter):
            response = self.client.get("/api/segments/samples", params={"dataset": "owner/data"})
        self.assertEqual(response.status_code, 200, response.text)
        self.assertEqual(response.json()["samples"], [{"uuid": "sample-1", "name": "sample"}])

    def test_dataset_review_endpoint_returns_automatic_outcomes(self):
        with patch("roadqa.api.SegmentsAdapter", FakeAdapter):
            response = self.client.post("/api/segments/dataset-review", json={
                "dataset": "owner/data", "batch": 119, "labelset": "ground-truth",
                "page": 1, "per_page": 100,
            })
        self.assertEqual(response.status_code, 200, response.text)
        body = response.json()
        self.assertEqual(body["dataset"], "owner/data")
        self.assertEqual(body["sample_count"], 1)
        self.assertIn(body["reports"][0]["verdict"], {"NOT IMPLEMENTED", "NEEDS REVIEW", "PASS", "WARNING", "FAIL"})

    def test_dataset_review_reports_missing_segments_key_as_service_unavailable(self):
        with patch.dict(os.environ, {"SEGMENTS_API_KEY": ""}):
            response = self.client.post("/api/segments/dataset-review", json={
                "dataset": "owner/data", "batch": 119, "labelset": "ground-truth",
                "page": 1, "per_page": 100,
            })
        self.assertEqual(response.status_code, 503)
        self.assertIn("No API key configured", response.json()["detail"])

    def test_direct_segments_label_fetch_uses_live_dataset_schema(self):
        with patch("roadqa.api.SegmentsAdapter", FakeAdapter):
            response = self.client.get("/api/segments/validate", params={
                "dataset": "owner/data", "sample_uuid": "sample-1"
            })
        self.assertEqual(response.status_code, 200, response.text)
        report = response.json()
        self.assertEqual(report["dataset_schema_status"], "loaded")
        self.assertEqual(report["category_geometry_types"]["1"], ["polyline"])
        self.assertEqual(report["annotations_checked"], 1)

    def test_correction_endpoint_creates_audit_only_proposal(self):
        with tempfile.TemporaryDirectory() as directory:
            db_path = str(Path(directory) / "roadqa.db")
            with patch("roadqa.api.connect", lambda: connect(db_path)):
                response = self.client.post("/api/corrections", json={
                    "original": {"category": "raw"},
                    "proposed": {"category": "reviewed"},
                    "reason": "Human review requested",
                    "actor": "qa-user",
                })
                self.assertEqual(response.status_code, 200, response.text)
                self.assertFalse(response.json()["original_modified"])
                proposal_id = response.json()["id"]
                approval = self.client.post(
                    f"/api/corrections/{proposal_id}/approve", params={"actor": "qa-approver"}
                )
                self.assertEqual(approval.status_code, 200, approval.text)
                self.assertFalse(approval.json()["original_modified"])
                con = connect(db_path)
                try:
                    row = con.execute(
                        "SELECT original_json,proposed_json,approval_status FROM correction_proposals WHERE id=?",
                        (response.json()["id"],),
                    ).fetchone()
                    audit = con.execute(
                        "SELECT action FROM audit_log ORDER BY id"
                    ).fetchall()
                finally:
                    con.close()
                self.assertEqual(json.loads(row["original_json"]), {"category": "raw"})
                self.assertEqual(json.loads(row["proposed_json"]), {"category": "reviewed"})
                self.assertEqual(row["approval_status"], "approved")
                self.assertEqual([item["action"] for item in audit],
                                 ["correction_proposed", "correction_approved"])
                history = self.client.get("/api/corrections?limit=10")
                self.assertEqual(history.status_code, 200, history.text)
                proposal = history.json()["proposals"][0]
                self.assertEqual(proposal["actor"], "qa-user")
                self.assertEqual(proposal["approved_by"], "qa-approver")
                self.assertEqual(proposal["original"], {"category": "raw"})
                self.assertEqual(proposal["proposed"], {"category": "reviewed"})

    def test_correction_history_rejects_invalid_limit(self):
        response = self.client.get("/api/corrections", params={"limit": 101})
        self.assertEqual(response.status_code, 422)

    def test_ml_training_accepts_four_reviewed_examples(self):
        examples = []
        for label, fill, y in ((0, "solid", 0), (0, "solid", 0), (1, "other", 2), (1, "other", 2)):
            examples.append({
                "label": label,
                "annotation": {
                    "category": "lane_line",
                    "geometry_type": "polyline",
                    "points": [[0, 0], [10, y]],
                    "attributes": {"fill": fill, "color": "white"},
                },
            })
        with tempfile.TemporaryDirectory() as directory:
            with patch.dict(os.environ, {"ROADQA_ML_MODEL": str(Path(directory) / "model.joblib")}):
                response = self.client.post("/api/ml/train", json={"examples": examples})
        self.assertEqual(response.status_code, 200, response.text)
        self.assertEqual(response.json()["training_rows"], 4)
        self.assertEqual(response.json()["status"], "trained_low_data_advisory")
        self.assertIsNone(response.json()["training_accuracy"])


if __name__ == "__main__":
    unittest.main()
