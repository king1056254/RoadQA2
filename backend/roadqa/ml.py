from __future__ import annotations

import json
import math
import os
from pathlib import Path
from typing import Any, Iterable

from .ruleset import get_class, load_ruleset

MODEL_FORMAT_VERSION = 2
MIN_EXAMPLES = 4


def _number(value: Any) -> float | None:
    if isinstance(value, bool) or not isinstance(value, (int, float)):
        return None
    result = float(value)
    return result if math.isfinite(result) else None


def _manual_profile(category: str) -> str:
    class_rules = get_class(load_ruleset(), category)
    if class_rules is None:
        return "unmapped"
    attributes = class_rules.get("attributes", {})
    required = sorted(name for name, spec in attributes.items() if spec.get("required"))
    allowed = {
        name: spec.get("values", [])
        for name, spec in sorted(attributes.items())
        if spec.get("type") in {"enum", "multi_enum"}
    }
    return json.dumps(
        {
            "geometry": class_rules.get("geometry"),
            "required_attributes": required,
            "allowed_values": allowed,
        },
        sort_keys=True,
        separators=(",", ":"),
    )


def annotation_features(annotation: dict[str, Any]) -> dict[str, Any]:
    """Extract stable annotation features plus constraints encoded from the manual."""
    raw_points = annotation.get("points")
    points = raw_points if isinstance(raw_points, list) else []
    numeric_points: list[tuple[float, float]] = []
    for point in points:
        if not isinstance(point, (list, tuple)) or len(point) < 2:
            continue
        x, y = _number(point[0]), _number(point[1])
        if x is not None and y is not None:
            numeric_points.append((x, y))

    xs = [point[0] for point in numeric_points]
    ys = [point[1] for point in numeric_points]
    width = max(xs) - min(xs) if xs else 0.0
    height = max(ys) - min(ys) if ys else 0.0
    diagonal = math.hypot(width, height)
    path_length = sum(
        math.dist(numeric_points[index], numeric_points[index + 1])
        for index in range(len(numeric_points) - 1)
    )
    attributes = annotation.get("attributes")
    if not isinstance(attributes, dict):
        attributes = {}
    attribute_tokens = {
        f"{name}={json.dumps(value, sort_keys=True, separators=(',', ':'), default=str)}"
        for name, value in attributes.items()
    }
    raw_links = annotation.get("links") or []
    link_tokens: set[str] = set()
    if isinstance(raw_links, list):
        for link in raw_links:
            if not isinstance(link, dict):
                continue
            target_category = link.get("target_category") or link.get("category")
            if target_category:
                link_tokens.add(f"category={target_category}")
            link_attributes = link.get("attributes")
            if isinstance(link_attributes, dict):
                link_tokens.update(
                    f"{name}={json.dumps(value, sort_keys=True, separators=(',', ':'), default=str)}"
                    for name, value in link_attributes.items()
                )
    category = str(annotation.get("category") or "")
    return {
        "category": category,
        "geometry_type": str(annotation.get("geometry_type") or ""),
        "manual_profile": _manual_profile(category),
        "attribute_tokens": sorted(attribute_tokens),
        "link_tokens": sorted(link_tokens),
        "link_count": len(raw_links) if isinstance(raw_links, list) else 0,
        "point_count": len(numeric_points),
        "width": width,
        "height": height,
        "attribute_count": len(attributes),
        "has_frame": annotation.get("frame") is not None,
        "has_track": annotation.get("track_id") is not None,
        "aspect_ratio": min(width, height) / max(width, height) if max(width, height) else 0.0,
        "path_density": path_length / diagonal if diagonal else 0.0,
    }


def model_path() -> Path:
    return Path(os.getenv("ROADQA_ML_MODEL", "roadqa-model.joblib")).resolve()


def _validate_examples(training_examples: Iterable[dict[str, Any]]) -> tuple[list[dict[str, Any]], list[int]]:
    examples = list(training_examples)
    if len(examples) < MIN_EXAMPLES:
        raise RuntimeError(f"At least {MIN_EXAMPLES} labeled examples are required")
    features: list[dict[str, Any]] = []
    labels: list[int] = []
    for index, example in enumerate(examples):
        if not isinstance(example, dict) or not isinstance(example.get("annotation"), dict):
            raise RuntimeError(f"Training example {index + 1} must contain an annotation object")
        label = example.get("label")
        if isinstance(label, bool) or label not in (0, 1):
            raise RuntimeError(f"Training example {index + 1} label must be 0 (clean) or 1 (correction required)")
        labels.append(int(label))
        features.append(annotation_features(example["annotation"]))
    if len(set(labels)) < 2:
        raise RuntimeError("Training data must contain both clean and correction-required examples")
    return features, labels


def _ratio_similarity(first: float, second: float) -> float:
    if first == 0 and second == 0:
        return 1.0
    return min(first, second) / max(first, second) if max(first, second) else 0.0


def _similarity(first: dict[str, Any], second: dict[str, Any]) -> float:
    scores: list[tuple[float, float]] = []
    for key, weight in (("category", 0.28), ("geometry_type", 0.10), ("manual_profile", 0.18)):
        if first.get(key) and second.get(key):
            scores.append((weight, float(first[key] == second[key])))

    first_attributes = set(first.get("attribute_tokens", []))
    second_attributes = set(second.get("attribute_tokens", []))
    union = first_attributes | second_attributes
    attribute_score = len(first_attributes & second_attributes) / len(union) if union else 1.0
    scores.append((0.18, attribute_score))

    first_links = set(first.get("link_tokens", []))
    second_links = set(second.get("link_tokens", []))
    link_union = first_links | second_links
    link_score = len(first_links & second_links) / len(link_union) if link_union else 1.0
    scores.append((0.06, link_score))
    scores.append((0.04, _ratio_similarity(
        float(first.get("link_count", 0)), float(second.get("link_count", 0))
    )))

    scores.append((0.08, _ratio_similarity(
        float(first.get("point_count", 0)), float(second.get("point_count", 0))
    )))
    scores.append((0.04, 1.0 - min(1.0, abs(
        float(first.get("aspect_ratio", 0)) - float(second.get("aspect_ratio", 0))
    ))))
    scores.append((0.04, _ratio_similarity(
        float(first.get("path_density", 0)), float(second.get("path_density", 0))
    )))
    total_weight = sum(weight for weight, _ in scores)
    return sum(weight * score for weight, score in scores) / total_weight if total_weight else 0.0


def _predict_few_shot(features: dict[str, Any], artifact: dict[str, Any]) -> dict[str, Any]:
    examples = artifact["examples"]
    neighbors = sorted(
        (
            (_similarity(features, example["features"]), int(example["label"]))
            for example in examples
        ),
        key=lambda item: item[0],
        reverse=True,
    )[: min(3, len(examples))]
    weights = [max(similarity, 0.01) ** 4 for similarity, _ in neighbors]
    positive_weight = sum(weight for weight, (_, label) in zip(weights, neighbors) if label == 1)
    total_weight = sum(weights)
    correction_score = positive_weight / total_weight if total_weight else 0.5
    nearest_similarity, nearest_label = neighbors[0]
    ambiguous = 0.35 <= correction_score <= 0.65
    low_similarity = nearest_similarity < 0.55
    needs_review = bool(nearest_label == 1 or ambiguous or low_similarity)
    return {
        "available": True,
        "method": "few_shot_similarity",
        "confidence": None,
        "similarity": round(nearest_similarity, 4),
        "correction_score": round(correction_score, 4),
        "nearest_example_label": nearest_label,
        "needs_review": needs_review,
        "model_limit": (
            f"{artifact['training_rows']} examples are not enough to establish generalization; "
            "output is advisory only."
        ),
    }


def train_model(training_examples: Iterable[dict[str, Any]]) -> dict[str, Any]:
    try:
        import joblib
    except ImportError as error:
        raise RuntimeError("Machine learning dependencies are not installed") from error

    features, labels = _validate_examples(training_examples)
    examples = [
        {"features": feature, "label": label}
        for feature, label in zip(features, labels)
    ]
    path = model_path()
    path.parent.mkdir(parents=True, exist_ok=True)
    artifact = {
        "format_version": MODEL_FORMAT_VERSION,
        "model_type": "manual_grounded_few_shot",
        "examples": examples,
        "training_rows": len(examples),
        "class_counts": {"clean": labels.count(0), "correction_required": labels.count(1)},
        "ruleset_id": load_ruleset()["ruleset_id"],
        "validation_status": "Not estimated: low-data examples do not provide independent validation.",
    }
    joblib.dump(artifact, path)
    return {
        "model": str(path),
        "training_rows": len(examples),
        "class_counts": artifact["class_counts"],
        "training_accuracy": None,
        "validation_status": artifact["validation_status"],
        "model_type": artifact["model_type"],
        "ruleset_id": artifact["ruleset_id"],
        "status": "trained_low_data_advisory",
    }


def predict_annotations(annotations: Iterable[dict[str, Any]]) -> list[dict[str, Any]]:
    items = list(annotations)
    try:
        import joblib
    except ImportError:
        return [{"available": False, "reason": "Machine learning dependencies are not installed"}
                for _ in items]
    path = model_path()
    if not path.exists():
        return [{"available": False, "reason": "No trained model is available"} for _ in items]
    try:
        artifact = joblib.load(path)
    except Exception as error:
        return [{"available": False, "reason": f"Could not load trained model: {error}"}
                for _ in items]

    results: list[dict[str, Any]] = []
    for annotation in items:
        features = annotation_features(annotation)
        if artifact.get("model_type") == "manual_grounded_few_shot":
            results.append(_predict_few_shot(features, artifact))
            continue
        pipeline = artifact.get("pipeline")
        if pipeline is None:
            results.append({"available": False, "reason": "Unsupported model artifact format"})
            continue
        legacy_features = [
            float(features["point_count"]),
            float(features["width"]),
            float(features["height"]),
            float(features["attribute_count"]),
            float(features["has_frame"]),
            float(features["has_track"]),
        ]
        probability = float(pipeline.predict_proba([legacy_features])[0][1])
        results.append({
            "available": True,
            "method": "legacy_logistic_regression",
            "confidence": round(probability, 4),
            "needs_review": probability >= 0.5,
            "model_limit": "Legacy model; training accuracy is not an independent validation score.",
        })
    return results
