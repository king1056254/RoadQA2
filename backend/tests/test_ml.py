import os
import tempfile
import unittest
from unittest.mock import patch

from roadqa.ml import predict_annotations, train_model


def example(label, fill, points):
    return {
        "annotation": {
            "category": "lane_line",
            "geometry_type": "polyline",
            "points": points,
            "attributes": {"fill": fill, "color": "white"},
        },
        "label": label,
    }


class FewShotModelTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.model = os.path.join(self.directory.name, "model.joblib")
        self.environment = patch.dict(os.environ, {"ROADQA_ML_MODEL": self.model})
        self.environment.start()
        self.addCleanup(self.environment.stop)
        self.addCleanup(self.directory.cleanup)

    def test_four_examples_train_advisory_model_without_accuracy_claim(self):
        result = train_model([
            example(0, "solid", [[0, 0], [10, 0]]),
            example(0, "solid", [[0, 0], [12, 0]]),
            example(1, "other", [[0, 0], [10, 2]]),
            example(1, "other", [[0, 0], [12, 2]]),
        ])
        self.assertEqual(result["training_rows"], 4)
        self.assertEqual(result["class_counts"], {"clean": 2, "correction_required": 2})
        self.assertIsNone(result["training_accuracy"])
        self.assertEqual(result["status"], "trained_low_data_advisory")

    def test_predictions_distinguish_close_clean_and_correction_examples(self):
        train_model([
            example(0, "solid", [[0, 0], [10, 0]]),
            example(0, "solid", [[0, 0], [12, 0]]),
            example(1, "other", [[0, 0], [10, 2]]),
            example(1, "other", [[0, 0], [12, 2]]),
        ])
        clean, correction = predict_annotations([
            example(0, "solid", [[0, 0], [10, 0]])["annotation"],
            example(1, "other", [[0, 0], [10, 2]])["annotation"],
        ])
        self.assertFalse(clean["needs_review"])
        self.assertTrue(correction["needs_review"])
        self.assertIsNone(correction["confidence"])
        self.assertGreaterEqual(correction["similarity"], 0.0)
        self.assertEqual(correction["method"], "few_shot_similarity")

    def test_training_requires_both_binary_classes(self):
        with self.assertRaisesRegex(RuntimeError, "both clean"):
            train_model([
                example(0, "solid", [[0, 0], [10, 0]]),
                example(0, "solid", [[0, 0], [12, 0]]),
                example(0, "solid", [[0, 0], [14, 0]]),
                example(0, "solid", [[0, 0], [16, 0]]),
            ])

    def test_unrelated_annotation_is_sent_to_review(self):
        train_model([
            example(0, "solid", [[0, 0], [10, 0]]),
            example(0, "solid", [[0, 0], [12, 0]]),
            example(1, "other", [[0, 0], [10, 2]]),
            example(1, "other", [[0, 0], [12, 2]]),
        ])
        prediction = predict_annotations([{
            "category": "traffic_sign",
            "geometry_type": "cuboid",
            "points": [],
            "attributes": {},
        }])[0]
        self.assertTrue(prediction["needs_review"])
        self.assertIn("not enough", prediction["model_limit"])

    def test_invalid_labels_are_rejected(self):
        with self.assertRaisesRegex(RuntimeError, "label must be 0"):
            train_model([
                example(0, "solid", [[0, 0], [10, 0]]),
                example(2, "other", [[0, 0], [10, 2]]),
                example(1, "other", [[0, 0], [12, 2]]),
                example(0, "solid", [[0, 0], [12, 0]]),
            ])


if __name__ == "__main__":
    unittest.main()
