from __future__ import annotations
from ..models import Annotation, Finding
from ..geometry import (polygon_self_intersects, polyline_self_intersects,
                        polygon_area, segment_lengths, ring, point_on_segment)
import math


def validate_geometry(anns: list[Annotation], rs: dict, batch: int | None = None) -> list[Finding]:
    out: list[Finding] = []
    for a in anns:
        if a.geometry_type not in ("polyline", "polygon"):
            continue
        pts = a.points
        need = 2 if a.geometry_type == "polyline" else 3
        if len(ring(pts) if a.geometry_type == "polygon" else pts) < need:
            out.append(Finding("GEO-001", "error", "failed",
                               f"{a.geometry_type} has too few vertices", a.id, a.category,
                               {"vertices": len(pts)}))
            continue
        if any(len(p) < 2 or any(c != c for c in p) for p in pts):
            out.append(Finding("GEO-002", "error", "failed", "Malformed or NaN vertex", a.id, a.category))
            continue
        dup = sum(1 for i in range(len(pts) - 1) if tuple(pts[i]) == tuple(pts[i + 1]))
        if dup:
            out.append(Finding("GEO-003", "warning", "warning",
                               f"{dup} consecutive duplicate vertices", a.id, a.category, {"count": dup}))
        if a.geometry_type == "polygon":
            if polygon_self_intersects(pts):
                out.append(Finding("GEO-004", "error", "failed", "Polygon self-intersects", a.id, a.category))
            elif polygon_area(pts) == 0:
                out.append(Finding("GEO-005", "error", "failed", "Polygon has zero area", a.id, a.category))
        else:
            if polyline_self_intersects(pts):
                out.append(Finding("GEO-006", "warning", "needs_review",
                                   "Polyline crosses itself (loops are valid only for e.g. cul-de-sacs)",
                                   a.id, a.category, source_ref="manual s8.5"))
            if a.attributes.get("estimation") in (True, "yes", "Yes", "YES"):
                estimated_endpoints = [tuple(p[:2]) for p in (pts[0], pts[-1])]
                visible_matches = []
                for candidate in anns:
                    if candidate.id == a.id or candidate.category != a.category or candidate.geometry_type != "polyline":
                        continue
                    if candidate.attributes.get("estimation") not in (False, "no", "No", "NO"):
                        continue
                    if not candidate.points:
                        continue
                    visible_points = [tuple(p[:2]) for p in candidate.points]
                    visible_matches.append(visible_points)
                for endpoint in estimated_endpoints:
                    connected = any(
                        math.dist(endpoint, visible_points[i]) <= rs.get("tolerance_m", 0.05)
                        or math.dist(endpoint, visible_points[i + 1]) <= rs.get("tolerance_m", 0.05)
                        or point_on_segment(endpoint, visible_points[i], visible_points[i + 1])
                        for visible_points in visible_matches
                        for i in range(len(visible_points) - 1)
                        if len(visible_points) > i + 1
                    )
                    if not connected:
                        out.append(Finding("GEO-008", "error", "failed",
                                           "Estimation=yes polyline endpoint is not connected to estimation=no geometry",
                                           a.id, a.category, {"endpoint": endpoint},
                                           "manual s14.1"))
                        break
            if a.category == "virtual_lane_center" and len(pts) > 2:
                L = [l for l in segment_lengths(pts) if l > 0]
                if L and max(L) / min(L) > 200:
                    out.append(Finding("GEO-007", "info", "needs_review",
                                       "Very uneven segment lengths", a.id, a.category))
        if batch is not None and batch >= 103 and a.category == "parking_stall" and a.geometry_type == "polygon":
            r = ring(pts)
            if len(r) != 4:
                out.append(Finding("GEO-009", "error", "failed",
                                   "Parking stall must be a 4-corner rectangle from batch 103",
                                   a.id, a.category, {"batch": batch}, "manual Table 1, batch 103"))
            else:
                angle_errors = []
                for i in range(4):
                    p0, p1, p2 = r[i - 1], r[i], r[(i + 1) % 4]
                    v1 = (p0[0] - p1[0], p0[1] - p1[1])
                    v2 = (p2[0] - p1[0], p2[1] - p1[1])
                    dot = v1[0] * v2[0] + v1[1] * v2[1]
                    cross = v1[0] * v2[1] - v1[1] * v2[0]
                    angle = math.degrees(math.acos(max(-1.0, min(1.0, dot /
                        (math.hypot(*v1) * math.hypot(*v2) if math.hypot(*v1) * math.hypot(*v2) else 1.0)))))
                    angle_errors.append(abs(angle - 90.0))
                if max(angle_errors) > 5.0:
                    out.append(Finding("GEO-010", "error", "failed",
                                       "Parking stall is not close to a 90-degree rectangle",
                                       a.id, a.category, {"batch": batch, "max_angle_error_degrees": max(angle_errors)},
                                       "manual Table 1, batch 103"))
    return out
