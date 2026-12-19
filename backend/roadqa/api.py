"""Private FastAPI service used by the PHP portal for QA and audit-only corrections."""
from __future__ import annotations
from contextlib import closing
import hmac
import json
import os
import sqlite3
from fastapi import Depends, FastAPI, Header, HTTPException, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from .engine import run_checks
from .models import annotation_from_dict
from .ruleset import load_ruleset
from .segments_adapter import SegmentsAdapter, SegmentsUnavailable, SegmentsAPIError
from .dataset_schema import to_mapping
from .db import (connect, create_correction_proposal, approve_correction_proposal,
                 list_correction_proposals)
from .ml import train_model, predict_annotations
from .ml import model_path

def require_engine_token(authorization: str | None = Header(default=None)) -> None:
    expected = os.getenv("ROADQA_ENGINE_TOKEN", "")
    if len(expected) < 32:
        raise HTTPException(503, "RoadQA engine authentication is not configured")
    scheme, separator, supplied = (authorization or "").partition(" ")
    if scheme.lower() != "bearer" or not separator or not hmac.compare_digest(supplied, expected):
        raise HTTPException(
            401,
            "A valid bearer token is required",
            headers={"WWW-Authenticate": "Bearer"},
        )


app = FastAPI(title="RoadQA AI", version="0.1.0")
app.add_middleware(CORSMiddleware, allow_origins=["http://127.0.0.1:5173", "http://localhost:5173"],
                   allow_methods=["GET", "POST"], allow_headers=["Content-Type"])


class ValidateRequest(BaseModel):
    annotations: list[dict]
    batch: int | None = None
    instruction_version: str | None = None


class CorrectionRequest(BaseModel):
    original: dict
    proposed: dict
    reason: str
    actor: str
    finding_id: int | None = None


class MLTrainRequest(BaseModel):
    examples: list[dict]


class MLPredictRequest(BaseModel):
    annotations: list[dict]


class DatasetReviewRequest(BaseModel):
    dataset: str
    batch: int | None = None
    labelset: str = "ground-truth"
    page: int = 1
    per_page: int = 100


@app.get("/api/health")
def health():
    return {"ok": True}


@app.get("/api/config/status")
def config_status(_: None = Depends(require_engine_token)):
    try:
        import joblib
        ml_dependencies = True
    except ImportError:
        ml_dependencies = False
    return {
        "ok": True,
        "segments_api_key_configured": bool(os.getenv("SEGMENTS_API_KEY", "").strip()),
        "ml_dependencies_available": ml_dependencies,
        "ml_model_trained": model_path().is_file(),
        "engine_token_configured": len(os.getenv("ROADQA_ENGINE_TOKEN", "")) >= 32,
    }


@app.get("/api/ruleset")
def ruleset(_: None = Depends(require_engine_token)):
    return load_ruleset()


@app.post("/api/validate")
def validate(req: ValidateRequest, _: None = Depends(require_engine_token)):
    if len(req.annotations) > 20000:
        raise HTTPException(413, "Too many annotations")
    return run_checks([annotation_from_dict(a) for a in req.annotations], req.batch,
                      instruction_version=req.instruction_version)


@app.post("/api/validate-label")
async def validate_label(label: UploadFile, sample: UploadFile | None = None, batch: int | None = None,
                         dataset: str | None = None, _: None = Depends(require_engine_token)):
    """Upload a Segments.ai label export (and optionally the sample JSON). Needs python-multipart."""
    from .segments_label import normalize_label
    from .sample import parse_sample
    try:
        schema = SegmentsAdapter().dataset(dataset) if dataset else None
        n = normalize_label(json.loads(await label.read()), dataset_schema=schema)
        ctx = parse_sample(json.loads(await sample.read())) if sample else None
    except SegmentsUnavailable as e:
        raise HTTPException(503, str(e)) from e
    except SegmentsAPIError as e:
        raise HTTPException(e.status_code, str(e)) from e
    except (ValueError, KeyError, json.JSONDecodeError) as e:
        raise HTTPException(400, f"Unrecognised label/sample format: {e}")
    rep = run_checks(n.annotations, batch, ctx, n.tracks, n.n_frames, n.unmapped,
                     "loaded" if schema is not None else "not_loaded", n.category_geometry_types,
                     n.category_names)
    rep["input"] = {"frames": n.n_frames, "tracks": len(n.tracks), "links": n.link_count}
    return rep


@app.get("/api/segments/schema")
def segments_schema(dataset: str, _: None = Depends(require_engine_token)):
    try:
        return {"dataset": dataset, **SegmentsAdapter().dataset_schema(dataset)}
    except SegmentsUnavailable as e:
        raise HTTPException(503, str(e)) from e
    except SegmentsAPIError as e:
        raise HTTPException(e.status_code, str(e)) from e
    except ValueError as e:
        raise HTTPException(502, f"Invalid Segments.ai dataset schema: {e}") from e


@app.get("/api/segments/samples")
def segments_samples(dataset: str, page: int = 1, per_page: int = 100,
                     _: None = Depends(require_engine_token)):
    if page < 1 or per_page < 1 or per_page > 100:
        raise HTTPException(422, "page must be positive and per_page must be between 1 and 100")
    try:
        samples = SegmentsAdapter().samples(dataset, page=page, per_page=per_page)
    except SegmentsUnavailable as e:
        raise HTTPException(503, str(e)) from e
    except SegmentsAPIError as e:
        raise HTTPException(e.status_code, str(e)) from e
    return {
        "dataset": dataset,
        "samples": [
            {"uuid": str(to_mapping(item)["uuid"]), "name": to_mapping(item).get("name")}
            for item in samples
        ],
    }


@app.get("/api/segments/validate")
def validate_segments_sample(dataset: str, sample_uuid: str, labelset: str = "ground-truth",
                             batch: int | None = None, _: None = Depends(require_engine_token)):
    from .segments_label import normalize_label
    try:
        adapter = SegmentsAdapter()
        schema = adapter.dataset(dataset)
        label = adapter.label(sample_uuid, labelset)
        n = normalize_label(adapter.label_mapping(label), dataset_schema=schema)
    except SegmentsUnavailable as e:
        raise HTTPException(503, str(e)) from e
    except SegmentsAPIError as e:
        raise HTTPException(e.status_code, str(e)) from e
    except (ValueError, KeyError) as e:
        raise HTTPException(502, f"Could not normalize Segments.ai label: {e}") from e
    report = run_checks(n.annotations, batch, tracks=n.tracks, n_frames=n.n_frames,
                        unmapped=n.unmapped, schema_status="loaded",
                        category_geometry_types=n.category_geometry_types,
                        category_names=n.category_names)
    report["input"] = {"frames": n.n_frames, "tracks": len(n.tracks), "links": n.link_count}
    return report


@app.post("/api/segments/dataset-review")
def review_segments_dataset(req: DatasetReviewRequest, _: None = Depends(require_engine_token)):
    from .segments_label import normalize_label
    try:
        adapter = SegmentsAdapter()
        schema = adapter.dataset(req.dataset)
        samples = adapter.samples(req.dataset, page=req.page, per_page=req.per_page)
        reports = []
        for item in samples:
            mapping = to_mapping(item)
            sample_uuid = str(mapping["uuid"])
            label = adapter.label(sample_uuid, req.labelset)
            n = normalize_label(adapter.label_mapping(label), dataset_schema=schema)
            report = run_checks(
                n.annotations, req.batch, tracks=n.tracks, n_frames=n.n_frames,
                unmapped=n.unmapped, schema_status="loaded",
                category_geometry_types=n.category_geometry_types,
                category_names=n.category_names,
            )
            report["input"] = {"frames": n.n_frames, "tracks": len(n.tracks), "links": n.link_count}
            report["sample"] = {"uuid": sample_uuid, "name": mapping.get("name")}
            reports.append(report)
    except SegmentsUnavailable as e:
        raise HTTPException(503, str(e)) from e
    except SegmentsAPIError as e:
        raise HTTPException(e.status_code, str(e)) from e
    except (ValueError, KeyError) as e:
        raise HTTPException(502, f"Could not review Segments.ai dataset: {e}") from e
    verdict_counts = {}
    for report in reports:
        verdict = report["verdict"]
        verdict_counts[verdict] = verdict_counts.get(verdict, 0) + 1
    return {
        "dataset": req.dataset,
        "page": req.page,
        "per_page": req.per_page,
        "sample_count": len(reports),
        "verdict_counts": verdict_counts,
        "reports": reports,
    }


@app.post("/api/ml/train")
def ml_train(req: MLTrainRequest, _: None = Depends(require_engine_token)):
    try:
        return train_model(req.examples)
    except RuntimeError as error:
        raise HTTPException(422, str(error)) from error


@app.post("/api/ml/predict")
def ml_predict(req: MLPredictRequest, _: None = Depends(require_engine_token)):
    return {"predictions": predict_annotations(req.annotations)}


@app.post("/api/corrections")
def propose_correction(req: CorrectionRequest, _: None = Depends(require_engine_token)):
    try:
        with closing(connect()) as con:
            proposal_id = create_correction_proposal(
                con, req.original, req.proposed, req.reason, req.actor, req.finding_id
            )
    except ValueError as e:
        raise HTTPException(422, str(e)) from e
    except sqlite3.IntegrityError as e:
        raise HTTPException(422, "finding_id must reference a recorded RoadQA finding") from e
    return {"id": proposal_id, "status": "pending", "original_modified": False}


@app.get("/api/corrections")
def correction_proposals(limit: int = 50, _: None = Depends(require_engine_token)):
    if limit < 1 or limit > 100:
        raise HTTPException(422, "limit must be between 1 and 100")
    with closing(connect()) as con:
        proposals = list_correction_proposals(con, limit)
    return {"proposals": proposals}


@app.post("/api/corrections/{proposal_id}/approve")
def approve_correction(proposal_id: int, actor: str, _: None = Depends(require_engine_token)):
    try:
        with closing(connect()) as con:
            approve_correction_proposal(con, proposal_id, actor)
    except ValueError as e:
        raise HTTPException(404, str(e)) from e
    return {"id": proposal_id, "status": "approved", "original_modified": False}

# Run: uvicorn roadqa.api:app --host 127.0.0.1 --port 8000
