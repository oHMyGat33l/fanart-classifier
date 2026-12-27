import os
import tempfile
import warnings
from contextlib import asynccontextmanager
from typing import Any

import mysql.connector
import numpy as np
import torch
import torch.nn as nn
import torch.nn.functional as F
from fastapi import FastAPI, File, HTTPException, UploadFile
from PIL import Image, ImageFilter, ImageOps
from torchvision import models, transforms

warnings.filterwarnings("ignore")

LOADED_MODELS: list[dict[str, Any]] = []
DEVICE = torch.device("cuda" if torch.cuda.is_available() else "cpu")

PREPROCESS = transforms.Compose([
    transforms.Resize((224, 224)),
    transforms.ToTensor(),
    transforms.Normalize(mean=[0.485, 0.456, 0.406], std=[0.229, 0.224, 0.225]),
])


def get_active_models_from_db() -> list[dict[str, Any]]:
    conn = mysql.connector.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"),
        user=os.getenv("DB_USER", "root"),
        password=os.getenv("DB_PASS", ""),
        database=os.getenv("DB_NAME", "fanart_classifier_db"),
    )
    cursor = conn.cursor(dictionary=True)
    cursor.execute("""
        SELECT id, code, name, architecture, checkpoint_path, weight
        FROM models
        WHERE is_active = 1
        ORDER BY id ASC
    """)
    rows = cursor.fetchall()
    cursor.close()
    conn.close()
    return rows


def build_model(code: str, architecture: str, num_classes: int = 2) -> tuple[nn.Module, str]:
    key = f"{code} {architecture}".lower()
    if "resnet50" in key or "resnet-50" in key or "resnet" in key:
        model = models.resnet50(weights=None)
        model.fc = nn.Linear(model.fc.in_features, num_classes)
        return model, "resnet50"
    if "efficientnet_b3" in key or "efficientnet-b3" in key or "efficientnet" in key:
        model = models.efficientnet_b3(weights=None)
        model.classifier[1] = nn.Linear(model.classifier[1].in_features, num_classes)
        return model, "efficientnet_b3"
    if "vit_b16" in key or "vit-b/16" in key or "vit" in key:
        model = models.vit_b_16(weights=None)
        model.heads.head = nn.Linear(model.heads.head.in_features, num_classes)
        return model, "vit_b16"
    raise ValueError(f"Arsitektur model belum didukung: {architecture}")


def jet_colormap_rgb(cam_2d: np.ndarray) -> np.ndarray:
    x = np.clip(cam_2d.astype(np.float32), 0.0, 1.0)
    r = np.clip(1.5 - np.abs(4.0 * x - 3.0), 0.0, 1.0)
    g = np.clip(1.5 - np.abs(4.0 * x - 2.0), 0.0, 1.0)
    b = np.clip(1.5 - np.abs(4.0 * x - 1.0), 0.0, 1.0)
    return (np.stack([r, g, b], axis=-1) * 255.0).astype(np.float32)


def normalize_cam_contrast(cam_2d: np.ndarray, power: float = 0.72) -> np.ndarray:
    arr = np.asarray(cam_2d, dtype=np.float32)
    arr = np.nan_to_num(arr, nan=0.0, posinf=1.0, neginf=0.0)
    lo = float(np.percentile(arr, 15))
    hi = float(np.percentile(arr, 98.5))
    if hi - lo < 1e-6:
        lo = float(arr.min())
        hi = float(arr.max())
    if hi - lo < 1e-6:
        return np.zeros_like(arr, dtype=np.float32)
    norm = np.clip((arr - lo) / (hi - lo), 0.0, 1.0)
    return np.power(norm, power).astype(np.float32)


def fallback_cam_map(pil_img: Image.Image, mode_hint: str, prob_ai: float) -> np.ndarray:
    base = pil_img.convert("RGB").resize((224, 224))
    gray = ImageOps.grayscale(base)

    if mode_hint == "resnet50":
        edges = np.asarray(gray.filter(ImageFilter.FIND_EDGES), dtype=np.float32)
        blur_radius = 10
    elif mode_hint == "efficientnet_b3":
        edges = np.asarray(gray.filter(ImageFilter.CONTOUR), dtype=np.float32)
        blur_radius = 7
    else:
        arr = np.asarray(gray, dtype=np.float32)
        patch = arr.reshape(14, 16, 14, 16).mean(axis=(1, 3))
        if prob_ai >= 0.5:
            patch = patch.max() - patch
        patch_img = Image.fromarray(np.clip(patch, 0, 255).astype(np.uint8)).resize(
            (224, 224), resample=Image.BILINEAR
        )
        grid = np.asarray(patch_img, dtype=np.float32)
        grid -= grid.min()
        if grid.max() > 0:
            grid /= grid.max()
        return np.clip(grid, 0.0, 1.0)

    blurred = Image.fromarray(np.clip(edges, 0, 255).astype(np.uint8)).filter(
        ImageFilter.GaussianBlur(radius=blur_radius)
    )
    cam = np.asarray(blurred, dtype=np.float32)
    cam -= cam.min()
    if cam.max() > 0:
        cam /= cam.max()
    return np.clip(cam, 0.0, 1.0)


def compute_gradcam_or_rollout(
    net: nn.Module,
    model_kind: str,
    input_tensor: torch.Tensor,
    target_idx: int,
    pil_img: Image.Image,
    prob_ai: float,
) -> np.ndarray:
    activations: list[torch.Tensor] = []
    gradients: list[torch.Tensor] = []
    attn_maps: list[torch.Tensor] = []
    hooks = []

    try:
        if model_kind == "resnet50":
            target_layer = net.layer4[-1]  # type: ignore[attr-defined]

            def fwd_hook(_, __, output):
                activations.append(output)

            def bwd_hook(_, __, grad_output):
                gradients.append(grad_output[0])

            hooks.append(target_layer.register_forward_hook(fwd_hook))
            hooks.append(target_layer.register_full_backward_hook(bwd_hook))

            net.zero_grad(set_to_none=True)
            with torch.enable_grad():
                x = input_tensor.detach().requires_grad_(True)
                logits = net(x)
                score = logits[:, target_idx].sum()
                score.backward()

            if activations and gradients:
                act = activations[0].detach()
                grad = gradients[0].detach()
                weights = grad.mean(dim=(2, 3), keepdim=True)
                cam = F.relu((weights * act).sum(dim=1, keepdim=True))
                cam = F.interpolate(cam, size=(224, 224), mode="bilinear", align_corners=False)
                cam_np = cam.squeeze().cpu().numpy()
                cam_np -= cam_np.min()
                if cam_np.max() > 0:
                    cam_np /= cam_np.max()
                    return np.clip(cam_np, 0.0, 1.0)

        elif model_kind == "efficientnet_b3":
            target_layer = net.features[-1]  # type: ignore[attr-defined]

            def fwd_hook(_, __, output):
                activations.append(output)

            def bwd_hook(_, __, grad_output):
                gradients.append(grad_output[0])

            hooks.append(target_layer.register_forward_hook(fwd_hook))
            hooks.append(target_layer.register_full_backward_hook(bwd_hook))

            net.zero_grad(set_to_none=True)
            with torch.enable_grad():
                x = input_tensor.detach().requires_grad_(True)
                logits = net(x)
                score = logits[:, target_idx].sum()
                score.backward()

            if activations and gradients:
                act = activations[0].detach()
                grad = gradients[0].detach()
                weights = grad.mean(dim=(2, 3), keepdim=True)
                cam = F.relu((weights * act).sum(dim=1, keepdim=True))
                cam = F.interpolate(cam, size=(224, 224), mode="bilinear", align_corners=False)
                cam_np = cam.squeeze().cpu().numpy()
                cam_np -= cam_np.min()
                if cam_np.max() > 0:
                    cam_np /= cam_np.max()
                    return np.clip(cam_np, 0.0, 1.0)

        elif model_kind == "vit_b16":
            def attn_hook(module, inp, _):
                x_in = inp[0].detach()
                qkv = F.linear(x_in, module.in_proj_weight, module.in_proj_bias)
                bsz, seq_len, embed_dim = x_in.shape
                num_heads = module.num_heads
                head_dim = embed_dim // num_heads
                qkv = qkv.reshape(bsz, seq_len, 3, num_heads, head_dim).permute(2, 0, 3, 1, 4)
                q, k, _ = qkv[0], qkv[1], qkv[2]
                attn = torch.matmul(q, k.transpose(-2, -1)) / (head_dim ** 0.5)
                attn = F.softmax(attn, dim=-1).mean(dim=1)
                attn_maps.append(attn)

            for blk in net.encoder.layers:  # type: ignore[attr-defined]
                hooks.append(blk.self_attention.register_forward_hook(attn_hook))

            with torch.no_grad():
                _ = net(input_tensor)

            if attn_maps:
                joint_attn = (
                    torch.eye(attn_maps[0].size(-1), device=attn_maps[0].device)
                    .unsqueeze(0)
                    .repeat(attn_maps[0].size(0), 1, 1)
                )
                for a in attn_maps:
                    a_aug = 0.5 * a + 0.5 * torch.eye(a.size(-1), device=a.device).unsqueeze(0)
                    a_aug = a_aug / a_aug.sum(dim=-1, keepdim=True)
                    joint_attn = torch.bmm(a_aug, joint_attn)

                cls_attn = joint_attn[0, 0, 1:]
                grid_size = int(cls_attn.numel() ** 0.5)
                if grid_size * grid_size == cls_attn.numel():
                    rollout = cls_attn.reshape(1, 1, grid_size, grid_size)
                    rollout = F.interpolate(rollout, size=(224, 224), mode="bilinear", align_corners=False)
                    r_np = rollout.squeeze().cpu().numpy()
                    r_np -= r_np.min()
                    if r_np.max() > 0:
                        r_np /= r_np.max()
                        return np.clip(r_np, 0.0, 1.0)

    except Exception:
        pass
    finally:
        for h in hooks:
            h.remove()

    return fallback_cam_map(pil_img, model_kind, prob_ai)


def save_overlay_heatmap(pil_img: Image.Image, cam_2d: np.ndarray, save_path: str, alpha: float = 0.62) -> None:
    base = pil_img.convert("RGB").resize((224, 224))
    base_np = np.asarray(base, dtype=np.float32)
    contrast_cam = normalize_cam_contrast(cam_2d, power=0.72)
    heat_rgb = jet_colormap_rgb(contrast_cam)

    dynamic_alpha = np.clip(0.28 + alpha * contrast_cam, 0.28, 0.82)[..., None]
    overlay = np.clip((1.0 - dynamic_alpha) * base_np + dynamic_alpha * heat_rgb, 0, 255).astype(np.uint8)
    os.makedirs(os.path.dirname(save_path), exist_ok=True)
    Image.fromarray(overlay).save(save_path)


def load_all_models_once() -> None:
    LOADED_MODELS.clear()
    active_rows = get_active_models_from_db()
    if not active_rows:
        raise RuntimeError("Tidak ada model aktif di tabel models.")

    total_weight = sum(float(m["weight"]) for m in active_rows)
    if total_weight <= 0:
        norm_weights = [1.0 / len(active_rows) for _ in active_rows]
    else:
        norm_weights = [float(m["weight"]) / total_weight for m in active_rows]

    for row, w in zip(active_rows, norm_weights):
        net, model_kind = build_model(row["code"], row["architecture"], num_classes=2)
        net = net.to(DEVICE)
        ckpt_path = row["checkpoint_path"]
        loaded_ckpt = False

        if ckpt_path and os.path.exists(ckpt_path):
            state = torch.load(ckpt_path, map_location=DEVICE)
            if isinstance(state, dict) and "model_state_dict" in state:
                state = state["model_state_dict"]
            elif isinstance(state, dict) and "state_dict" in state:
                state = state["state_dict"]
            net.load_state_dict(state, strict=False)
            loaded_ckpt = True

        net.eval()
        LOADED_MODELS.append({
            "id": int(row["id"]),
            "code": row["code"],
            "name": row["name"],
            "kind": model_kind,
            "weight": float(w),
            "net": net,
            "loaded_ckpt": loaded_ckpt,
        })

    dummy = torch.zeros((1, 3, 224, 224), device=DEVICE)
    with torch.inference_mode():
        for item in LOADED_MODELS:
            if DEVICE.type == "cuda":
                with torch.amp.autocast("cuda", dtype=torch.float16):
                    _ = item["net"](dummy)
            else:
                _ = item["net"](dummy)


@asynccontextmanager
async def lifespan(app: FastAPI):
    load_all_models_once()
    yield
    LOADED_MODELS.clear()


app = FastAPI(title="Fanart Ensemble Inference Server", lifespan=lifespan)


@app.get("/health")
def health() -> dict[str, Any]:
    return {
        "status": "ok",
        "device": str(DEVICE),
        "cuda_available": torch.cuda.is_available(),
        "models_loaded": [
            {"id": m["id"], "code": m["code"], "name": m["name"], "weight": round(m["weight"], 4), "ckpt": m["loaded_ckpt"]}
            for m in LOADED_MODELS
        ],
    }


@app.post("/predict")
async def predict(
    image: UploadFile = File(...),
    xai_out: str | None = None,
    xai_dir: str | None = None,
) -> dict[str, Any]:
    if not LOADED_MODELS:
        raise HTTPException(status_code=500, detail="Model belum dimuat di memori.")

    content = await image.read()
    if not content:
        raise HTTPException(status_code=400, detail="File gambar kosong.")

    tmp_path = None
    try:
        with tempfile.NamedTemporaryFile(delete=False, suffix=".img") as tmp:
            tmp.write(content)
            tmp_path = tmp.name

        pil_img = Image.open(tmp_path).convert("RGB")
        input_tensor = PREPROCESS(pil_img).unsqueeze(0).to(DEVICE)

        ens_prob_human = 0.0
        ens_prob_ai = 0.0
        model_details = []
        cam_by_kind: dict[str, np.ndarray] = {}

        for item in LOADED_MODELS:
            model_kind = item["kind"]
            if not item["loaded_ckpt"]:
                p_human, p_ai = 0.5, 0.5
                cam_map = fallback_cam_map(pil_img, model_kind, p_ai)
            else:
                with torch.no_grad():
                    if DEVICE.type == "cuda":
                        with torch.amp.autocast("cuda", dtype=torch.float16):
                            logits = item["net"](input_tensor)
                    else:
                        logits = item["net"](input_tensor)

                    probs = F.softmax(logits.float(), dim=1).squeeze(0).cpu().numpy()
                    p_human = float(probs[1])
                    p_ai = float(probs[0])

                target_idx = 0 if p_ai >= p_human else 1
                cam_map = compute_gradcam_or_rollout(
                    item["net"], model_kind, input_tensor, target_idx, pil_img, p_ai
                )

            pred_lbl = "ai" if p_ai >= p_human else "human"
            w = item["weight"]
            ens_prob_human += w * p_human
            ens_prob_ai += w * p_ai
            cam_by_kind[model_kind] = cam_map

            model_details.append({
                "model_id": item["id"],
                "code": item["code"],
                "name": item["name"],
                "weight": round(w, 4),
                "predicted_label": pred_lbl,
                "prob_human": round(p_human, 5),
                "prob_ai": round(p_ai, 5),
            })

        final_label = "ai" if ens_prob_ai >= ens_prob_human else "human"

        target_dir = xai_dir if (xai_dir and xai_dir.strip()) else (os.path.dirname(xai_out) if xai_out else None)
        kind_to_filename = {
            "resnet50": "resnet50_gradcam.png",
            "efficientnet_b3": "efficientnet_b3_gradcam.png",
            "vit_b16": "vit_b16_rollout.png",
        }

        if target_dir:
            os.makedirs(target_dir, exist_ok=True)
            for kind, fname in kind_to_filename.items():
                fmap = cam_by_kind[kind] if kind in cam_by_kind else fallback_cam_map(pil_img, kind, ens_prob_ai)
                save_overlay_heatmap(pil_img, fmap, os.path.join(target_dir, fname), alpha=0.62)

        if xai_out:
            if "resnet50" in cam_by_kind:
                primary_map = cam_by_kind["resnet50"]
            elif "efficientnet_b3" in cam_by_kind:
                primary_map = cam_by_kind["efficientnet_b3"]
            elif "vit_b16" in cam_by_kind:
                primary_map = cam_by_kind["vit_b16"]
            else:
                primary_map = fallback_cam_map(pil_img, "resnet50", ens_prob_ai)
            save_overlay_heatmap(pil_img, primary_map, xai_out, alpha=0.62)

        return {
            "success": True,
            "predicted_label": final_label,
            "confidence_human": round(float(ens_prob_human), 5),
            "confidence_ai": round(float(ens_prob_ai), 5),
            "models": model_details,
        }
    except HTTPException:
        raise
    except Exception as exc:
        raise HTTPException(status_code=500, detail=str(exc))
    finally:
        if tmp_path and os.path.exists(tmp_path):
            try:
                os.remove(tmp_path)
            except OSError:
                pass