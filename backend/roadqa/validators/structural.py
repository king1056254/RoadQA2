from __future__ import annotations
from ..models import Annotation, Finding
from ..ruleset import get_class, is_yesno


def validate_structural(anns: list[Annotation], rs: dict, batch: int | None = None) -> list[Finding]:
    out: list[Finding] = []
    seen: dict[str, int] = {}
    for a in anns:
        seen[a.id] = seen.get(a.id, 0) + 1
    for i, n in seen.items():
        if n > 1 or not i:
            out.append(Finding("STR-001", "critical", "failed",
                               f"Duplicate or empty annotation id '{i}' ({n}x)", i or None))

    for a in anns:
        if a.category.startswith("unmapped:"):
            continue  # reported once per category by the engine (MAP-001)
        cls = get_class(rs, a.category)
        if cls is None:
            if a.meta.get("category_confidence") == "dataset_schema":
                out.append(Finding("MAP-002", "info", "unverified",
                                   f"Category '{a.category}' is present in the dataset schema but has no confirmed RoadQA rules",
                                   a.id, a.category, {"category_id": a.meta.get("category_id")},
                                   "dataset task_attributes.categories"))
            else:
                out.append(Finding("STR-002", "error", "failed",
                                   f"Unknown category '{a.category}' (not in ruleset)", a.id, a.category))
            continue
        if batch is not None and batch >= 77:
            removed = rs.get("batch_changes", {}).get("77", {}).get("removed_attributes", {})
            for name in removed.get(a.category, []):
                if name in a.attributes:
                    out.append(Finding("STR-008", "error", "failed",
                                       f"Attribute '{name}' was removed in batch 77 and later",
                                       a.id, a.category, {"attribute": name, "batch": batch},
                                       "manual Table 1, batch 77"))
            if a.category == "no_label_zone":
                out.append(Finding("STR-011", "warning", "needs_review",
                                   "Class 'no_label_zone' was renamed to 'no_label_zone_ltd' in batch 77 and later",
                                   a.id, a.category, {"batch": batch},
                                   "manual Table 1, batch 77"))
        if batch is not None and batch >= 114 and a.category == "parallel_parking":
            out.append(Finding("STR-012", "error", "failed",
                               "Parallel parking regions are no longer labelled as polygons from batch 114; use lane_line",
                               a.id, a.category, {"batch": batch},
                               "manual Table 1, batch 114"))
        ref = f"manual s{cls['section']}"
        if cls.get("confirm_always"):
            out.append(Finding("STR-009", "warning", "needs_review",
                               "Class 'other' must not be a default: seek confirmation", a.id, a.category,
                               source_ref="manual s10"))
        g = cls["geometry"]
        if g != "any" and a.geometry_type != g:
            schema_types = a.meta.get("schema_geometry_types")
            if schema_types and a.geometry_type in schema_types:
                if a.meta.get("category_confidence") != "dataset_schema":
                    continue
            out.append(Finding("STR-003", "error", "failed",
                               f"Geometry is {a.geometry_type}, expected {g}"
                               + ("; category name came from the dataset schema" if a.meta.get("category_confidence") == "dataset_schema" else ""),
                               a.id, a.category, {"expected": g, "actual": a.geometry_type,
                                                  "schema_geometry_types": schema_types}, ref))
        for name, spec in cls["attributes"].items():
            if "min_batch" in spec and (batch is None or batch < spec["min_batch"]):
                if batch is None and name not in a.attributes:
                    out.append(Finding("STR-010", "info", "unverified",
                                       f"Attribute '{name}' only applies from batch {spec['min_batch']}; batch unknown",
                                       a.id, a.category, source_ref=ref))
                continue
            if name not in a.attributes or a.attributes[name] in (None, ""):
                if spec.get("required"):
                    out.append(Finding("STR-004", "error", "failed",
                                       f"Missing mandatory attribute '{name}'", a.id, a.category,
                                       {"attribute": name}, ref))
                continue
            v = a.attributes[name]
            t = spec["type"]
            if t == "yesno" and not is_yesno(v):
                out.append(Finding("STR-005", "error", "failed",
                                   f"Attribute '{name}' must be yes/no, got {v!r}", a.id, a.category,
                                   {"attribute": name, "value": v}, ref))
            elif t == "enum":
                if v not in spec["values"]:
                    out.append(Finding("STR-005", "error", "failed",
                                       f"Attribute '{name}' has invalid value {v!r}", a.id, a.category,
                                       {"attribute": name, "value": v, "allowed": spec["values"]}, ref))
                elif v in spec.get("confirm_values", []):
                    out.append(Finding("STR-006", "warning", "needs_review",
                                       f"'{name}={v}' requires confirmation before use", a.id, a.category,
                                       {"attribute": name, "value": v}, ref))
            elif t == "multi_enum":
                vals = v if isinstance(v, list) else [v]
                bad = [x for x in vals if x not in spec["values"]]
                if bad or not vals:
                    out.append(Finding("STR-005", "error", "failed",
                                       f"Attribute '{name}' has invalid values {bad or vals!r}", a.id, a.category,
                                       {"attribute": name, "allowed": spec["values"]}, ref))
            elif t == "integer":
                if isinstance(v, bool) or not isinstance(v, (int, float)):
                    out.append(Finding("STR-005", "error", "failed",
                                       f"Attribute '{name}' must be an integer, got {v!r}", a.id, a.category,
                                       {"attribute": name, "value": v}, ref))
        unknown = (set(a.attributes) - set(cls["attributes"])) if cls["attributes"] else set()
        for name in sorted(unknown):
            out.append(Finding("STR-007", "warning", "needs_review",
                               f"Attribute '{name}' is not in the ruleset for '{a.category}'", a.id, a.category,
                               {"attribute": name}, ref))
    return out
