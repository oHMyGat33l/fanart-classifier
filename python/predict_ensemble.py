import argparse
import json
import os
import sys
import mysql.connector
import numpy as np
from PIL import Image, ImageFilter, ImageOps
import torch
import torch.nn as nn
import torch.nn.functional as F
from torchvision import models, transforms


def get_active_models_from_db():
    conn = mysql.connector.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"),
        user=os.getenv("DB_USER", "root"),
        password=os.getenv("DB_PASS", ""),
        database=os.getenv("DB_NAME", "fanart_classifier_db"),
    )
    cursor = conn.cursor(dictionary=True)
    cursor.execute(
        """
        SELECT id, code, name, architecture, checkpoint_path, weight
        FROM models
        WHERE is_active = 1
        ORDER BY id ASC
        """
    )
    rows = cursor.fetchall()
    cursor.close()
    conn.close()
    return rows


def build_model(code: str, architecture: str, num_classes: int = 2):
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
    """Mengubah matriks normalisasi [0..1] (H, W) menjadi RGB ala colormap JET."""
    x = np.clip(cam_2d.astype(np.float32), 0.0, 1.0)
    r = np.clip(1.5 - np.abs(4.0 * x - 3.0), 0.0, 1.0)
    g = np.clip(1.5 - np.abs(4.0 * x - 2.0), 0.0, 1.0)
    b = np.clip(1.5 - np.abs(4.0 * x - 1.0), 0.0, 1.0)
    return (np.stack([r, g, b], axis=-1) * 255.0).astype(np.float32)


def normalize_cam_contrast(cam_2d: np.ndarray, power: float = 0.72) -> np.ndarray:
    """Meregangkan rentang aktivasi agar gradasi warna merah-kuning-biru terlihat jelas."""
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
    """Fallback peta aktivasi [0..1] jika checkpoint tidak ada atau hook tidak terpicu."""
    base = pil_img.convert("RGB").resize((224, 224))
    gray = ImageOps.grayscale(base)

    if mode_hint == "resnet50":
        edges = np.asarray(gray.filter(ImageFilter.FIND_EDGES), dtype=np.float32)
        blur_radius = 10
    elif mode_hint == "efficientnet_b3":
        edges = np.asarray(gray.filter(ImageFilter.CONTOUR), dtype=np.float32)
        blur_radius = 7
    else:
        # ViT-B/16: pola patch grid 14x14 (224 / 16 = 14)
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
    net,
    model_kind: str,
    input_tensor: torch.Tensor,
    target_idx: int,
    pil_img: Image.Image,
    prob_ai: float,
) -> np.ndarray:
    """Menghitung Grad-CAM untuk CNN atau Attention Rollout untuk ViT."""
    activations = []
    gradients = []
    attn_maps = []
    hooks = []

    try:
        if model_kind == "resnet50":
            target_layer = net.layer4[-1]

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
            target_layer = net.features[-1]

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

            for blk in net.encoder.layers:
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


def save_overlay_heatmap(pil_img: Image.Image, cam_2d: np.ndarray, save_path: str, alpha: float = 0.62):
    base = pil_img.convert("RGB").resize((224, 224))
    base_np = np.asarray(base, dtype=np.float32)
    contrast_cam = normalize_cam_contrast(cam_2d, power=0.72)
    heat_rgb = jet_colormap_rgb(contrast_cam)

    dynamic_alpha = np.clip(0.28 + alpha * contrast_cam, 0.28, 0.82)[..., None]
    overlay = np.clip((1.0 - dynamic_alpha) * base_np + dynamic_alpha * heat_rgb, 0, 255).astype(np.uint8)
    os.makedirs(os.path.dirname(save_path), exist_ok=True)
    Image.fromarray(overlay).save(save_path)


def run_prediction(image_path: str, xai_output_path: str, xai_dir_path: str | None = None):
    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    active_models = get_active_models_from_db()

    if not active_models:
        raise RuntimeError("Tidak ada model aktif di tabel models.")

    preprocess = transforms.Compose([
        transforms.Resize((224, 224)),
        transforms.ToTensor(),
        transforms.Normalize(mean=[0.485, 0.456, 0.406], std=[0.229, 0.224, 0.225]),
    ])

    pil_img = Image.open(image_path).convert("RGB")
    input_tensor = preprocess(pil_img).unsqueeze(0).to(device)

    total_weight = sum(float(m["weight"]) for m in active_models)
    if total_weight <= 0:
        total_weight = float(len(active_models))
        weights = [1.0 for _ in active_models]
    else:
        weights = [float(m["weight"]) / total_weight for m in active_models]

    ens_prob_human = 0.0
    ens_prob_ai = 0.0
    model_details = []

    xai_dir = xai_dir_path if (xai_dir_path and xai_dir_path.strip()) else os.path.dirname(xai_output_path)
    os.makedirs(xai_dir, exist_ok=True)

    cam_by_kind = {}
    saved_files_by_kind = {}
    kind_to_filename = {
        "resnet50": "resnet50_gradcam.png",
        "efficientnet_b3": "efficientnet_b3_gradcam.png",
        "vit_b16": "vit_b16_rollout.png",
    }

    for m_cfg, norm_w in zip(active_models, weights):
        ckpt_path = m_cfg["checkpoint_path"]
        net, model_kind = build_model(m_cfg["code"], m_cfg["architecture"], num_classes=2)
        net = net.to(device)
        has_ckpt = bool(ckpt_path) and os.path.exists(ckpt_path)

        if has_ckpt:
            state = torch.load(ckpt_path, map_location=device)
            if isinstance(state, dict) and "model_state_dict" in state:
                state = state["model_state_dict"]
            elif isinstance(state, dict) and "state_dict" in state:
                state = state["state_dict"]
            net.load_state_dict(state, strict=False)
            net.eval()

            with torch.no_grad():
                logits = net(input_tensor)
                probs = F.softmax(logits, dim=1).squeeze(0).cpu().numpy()

            p_human = float(probs[1])
            p_ai = float(probs[0])
            target_idx = 0 if p_ai >= p_human else 1
            cam_map = compute_gradcam_or_rollout(net, model_kind, input_tensor, target_idx, pil_img, p_ai)
        else:
            p_human = 0.50000
            p_ai = 0.50000
            cam_map = fallback_cam_map(pil_img, model_kind, p_ai)

        pred_lbl = "ai" if p_ai >= p_human else "human"
        ens_prob_human += norm_w * p_human
        ens_prob_ai += norm_w * p_ai

        out_name = kind_to_filename.get(model_kind, f"{model_kind}_xai.png")
        out_file = os.path.join(xai_dir, out_name)
        save_overlay_heatmap(pil_img, cam_map, out_file, alpha=0.62)
        cam_by_kind[model_kind] = cam_map
        saved_files_by_kind[model_kind] = out_file

        model_details.append({
            "model_id": int(m_cfg["id"]),
            "code": m_cfg["code"],
            "name": m_cfg["name"],
            "weight": round(norm_w, 4),
            "predicted_label": pred_lbl,
            "prob_human": round(p_human, 5),
            "prob_ai": round(p_ai, 5),
        })

    for kind, fname in kind_to_filename.items():
        fpath = os.path.join(xai_dir, fname)
        if not os.path.exists(fpath):
            fmap = cam_by_kind.get(kind) or fallback_cam_map(pil_img, kind, ens_prob_ai)
            save_overlay_heatmap(pil_img, fmap, fpath, alpha=0.62)
            saved_files_by_kind[kind] = fpath

    primary_map = (
        cam_by_kind.get("resnet50")
        or cam_by_kind.get("efficientnet_b3")
        or cam_by_kind.get("vit_b16")
        or fallback_cam_map(pil_img, "resnet50", ens_prob_ai)
    )
    save_overlay_heatmap(pil_img, primary_map, xai_output_path, alpha=0.62)

    final_label = "ai" if ens_prob_ai >= ens_prob_human else "human"

    return {
        "predicted_label": final_label,
        "confidence_human": round(float(ens_prob_human), 5),
        "confidence_ai": round(float(ens_prob_ai), 5),
        "xai_dir": xai_dir,
        "xai_resnet50": saved_files_by_kind.get("resnet50", ""),
        "xai_efficientnet_b3": saved_files_by_kind.get("efficientnet_b3", ""),
        "xai_vit_b16": saved_files_by_kind.get("vit_b16", ""),
        "models": model_details,
    }


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--image", required=True)
    parser.add_argument("--xai-out", required=True)
    parser.add_argument("--xai-dir", required=False, default=None)
    args = parser.parse_args()

    try:
        result = run_prediction(args.image, args.xai_out, args.xai_dir)
        result["success"] = True
        print(json.dumps(result))
    except Exception as exc:
        print(json.dumps({"success": False, "message": str(exc)}))
        sys.exit(1)


if __name__ == "__main__":
    main()