from __future__ import annotations
from collections import Counter
from .models import Annotation, Finding
from .ruleset import load_ruleset
from .validators.structural import validate_structural
from .validators.geometric import validate_geometry
from .validators.relationship import (validate_relationships, validate_reverse_links,
                                      validate_vlc_connectivity, validate_signal_links)
from .validators.temporal import validate_temporal
from .validators.context import validate_in_tile
from .validators.road_segments import validate_road_segments
from .validators.zones import validate_zones
from .sample import SampleContext
from dataclasses import asdict
from .ml import predict_annotations

# Checks required for full inspection that are NOT implemented are always reported.
NOT_IMPLEMENTED = [
    "image-based semantic checks: no image/sensor interpretation module",
    "5 cm target-accuracy comparison: the supplied label has no LiDAR/reference surface data",
    "temporal interpolation and occlusion validation; current checks cover static presence/drift only",
    "intersection boundary alignment to stop lines, crosswalks, and road edges",
    "U-turn lane-0 classification, 8 m gap measurement, and sign/road-layout exceptions",
    "road-segment starts at DoT, lane-count, and VLC-shape changes; polygon split completeness",
    "estimation endpoint connection to visible estimation=no geometry",
    "visual legality/completeness of VLC and traffic-light/sign connections",
    "dataset-schema attribute constraints for categories without confirmed RoadQA rules",
    "reverse-link checks are disabled because the supplied manual defines directional links, not reciprocity",
    "correction application and Segments.ai write-back; proposals are audit-only",
]


def run_checks(raw: list[Annotation], batch: int | None = None, ctx: SampleContext | None = None,
               tracks: dict | None = None, n_frames: int = 0, unmapped: dict | None = None,
               schema_status: str | None = None,
               category_geometry_types: dict[str, list[str]] | None = None,
               category_names: dict[str, str] | None = None,
               instruction_version: str | None = None) -> dict:
    rs = load_ruleset()
    findings: list[Finding] = []
    findings += validate_structural(raw, rs, batch)
    findings += validate_geometry(raw, rs, batch)
    findings += validate_zones(raw)
    findings += validate_road_segments(raw)
    findings += validate_relationships(raw, rs)
    findings += validate_reverse_links(raw, rs)
    findings += validate_vlc_connectivity(raw, rs)
    findings += validate_signal_links(raw, batch)
    if tracks:
        findings += validate_temporal(tracks, n_frames)
    ml_predictions = predict_annotations([asdict(annotation) for annotation in raw])
    suspicious = [prediction for prediction in ml_predictions if prediction.get("available") and prediction.get("needs_review")]
    if suspicious:
        model_score = max(float(prediction.get("similarity", prediction.get("confidence", 0.0)))
                          for prediction in suspicious)
        review_ids = [
            annotation.id for annotation, prediction in zip(raw, ml_predictions)
            if prediction.get("available") and prediction.get("needs_review")
        ][:20]
        prediction_methods = sorted({
            str(prediction.get("method"))
            for prediction in suspicious if prediction.get("method")
        })
        findings.append(Finding(
            "ML-001",
            "warning",
            "needs_review",
            "The advisory model found annotations that are uncertain or similar to reviewed corrections",
            evidence={
                "maximum_example_similarity": model_score,
                "review_count": len(suspicious),
                "sample_annotation_ids": review_ids,
                "methods": prediction_methods,
            },
            source_ref="Manual-grounded few-shot similarity model",
            recommended_action="Review the listed annotations. This low-data model is advisory and must not approve or reject work by itself.",
        ))
    for cid, u in (unmapped or {}).items():
        findings.append(Finding("MAP-001", "info", "unverified",
                                f"Category id {cid} ({u['tracks']} tracks, {u['types']}) is not in the category map: its annotations were NOT checked"))
    if ctx is not None:
        findings += validate_in_tile(raw, ctx)
    if schema_status == "not_loaded":
        findings.append(Finding("MAP-000", "info", "unverified",
                                "Dataset schema was not loaded; category IDs and names are not verified"))
    counts = Counter(f.status for f in findings)
    sev = Counter(f.severity for f in findings)
    blocking = counts["failed"] > 0
    unresolved = counts["needs_review"] + counts["unverified"] > 0
    if blocking:
        verdict = "FAIL"
    elif unresolved:
        verdict = "NEEDS REVIEW"
    elif counts["warning"] > 0:
        verdict = "WARNING"
    elif NOT_IMPLEMENTED:
        verdict = "NOT IMPLEMENTED"
    else:
        verdict = "PASS"
    return {
        "ruleset_id": rs["ruleset_id"],
        "ruleset_status": rs["status"],
        "annotations_checked": len(raw),
        "batch": batch,
        "instruction_version": instruction_version,
        "verdict": verdict,
        "counts_by_status": dict(counts),
        "counts_by_severity": dict(sev),
        "counts_by_rule": dict(Counter(f.rule_id for f in findings)),
        "checks_not_implemented": NOT_IMPLEMENTED,
        "module_status": [
            {"module": name, "status": "NOT IMPLEMENTED"} for name in NOT_IMPLEMENTED
        ],
        "dataset_schema_status": schema_status or "not_required",
        "dataset_categories": [
            {"id": category_id, "name": name}
            for category_id, name in (category_names or {}).items()
        ],
        "category_geometry_types": category_geometry_types or {},
        "findings": [f.to_dict() for f in findings],
    }
