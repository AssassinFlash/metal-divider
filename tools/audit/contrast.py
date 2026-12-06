#!/usr/bin/env python3
"""Measure rendered glyphs against the same pixels with their ink removed.

    just contrast --session md24 --current --selector '[id$="-mid-cta"]'
    just contrast --width 390 --height 844 --pages /patterns/ --selector '.md-archive-beam'
    just contrast --self-check

The black and white calibration frames locate glyphs even when the actual ink
matches its backdrop. They also measure antialiasing coverage. Each text run
is checked in short horizontal segments so a bright patch behind a single
word on a photograph cannot disappear in a page-wide average.
"""

from __future__ import annotations

import argparse
import io
import json
import os
import shutil
import subprocess
import tempfile
from pathlib import Path

import numpy as np
from PIL import Image, ImageCms, ImageDraw, ImageFont


def luminance(rgb):
    srgb = np.clip(rgb, 0, 255) / 255
    linear = np.where(srgb <= 0.04045, srgb / 12.92, ((srgb + 0.055) / 1.055) ** 2.4)
    return linear @ np.array([0.2126, 0.7152, 0.0722])


def contrast(a, b):
    return (np.maximum(a, b) + 0.05) / (np.minimum(a, b) + 0.05)


def read_run(frames, run, scale):
    """Recover full-coverage ink from the measured black/white glyph mask.

    CSS opacity on the element or its ancestors stays in the reported colour.
    Only antialiasing is removed. Unpainted or occluded runs stay unmeasured.
    """
    worst = None
    for box in run["rects"]:
        x1, y1 = np.maximum(0, np.floor(np.asarray(box[:2]) * scale)).astype(int)
        x2, y2 = np.ceil(np.asarray(box[2:]) * scale).astype(int)
        actual, bare, black, white = [f[y1:y2, x1:x2].astype(float) for f in frames]
        if not actual.size:
            continue
        coverage = (white - black) / (255 * run["opacity"])
        if np.mean(coverage.min(axis=2) < -0.08) > 0.02:
            return {"status": "unmeasured", "reason": "backdrop or geometry changed between frames"}
        strength = coverage.min(axis=2)
        strongest = strength.max()
        if strongest < 0.18:
            continue
        core = strength >= min(0.65, strongest * 0.8)
        ink = np.clip(bare + (actual - bare) / np.clip(coverage, 0.1, 1), 0, 255)
        ratios = contrast(luminance(ink), luminance(bare))
        step = max(1, round(12 * scale[0]))
        for left in range(0, actual.shape[1], step):
            take = core[:, left:left + step]
            if not np.any(take):
                continue
            sample = ratios[:, left:left + step][take]
            median = float(np.median(sample))
            if worst is None or median < worst[0]:
                local = np.argmin(np.abs(sample - median))
                rgb = ink[:, left:left + step][take][local]
                bg = bare[:, left:left + step][take][local]
                worst = median, rgb.round().astype(int).tolist(), bg.astype(int).tolist()
    if worst is None:
        return {"status": "unmeasured", "reason": "no calibrated glyph pixels"}
    ratio, fg, bg = worst
    bronze = run["control"] and max(abs(x-y) for x, y in zip(bg, [140, 106, 63])) <= 2
    need = 7.0 if run["largeHeading"] else 4.65 if bronze else 4.5
    return {"status": "pass" if ratio >= need else "fail", "ratio": round(ratio, 3),
            "need": need, "ink": fg, "backdrop": bg}


def self_check():
    mask_image = Image.new("L", (192, 42))
    ImageDraw.Draw(mask_image).text((2, 1), "Foshan workshop", font=ImageFont.load_default(size=19), fill=255)
    glyph = np.asarray(mask_image, dtype=float)[..., None] / 255
    dark = np.full((42, 192, 3), 24.0)
    photo = dark.copy()
    photo[:, 86:121] = [234, 228, 214]
    for name, background, fg, op, want in [
        ("matching ink on a dark sibling", dark, [24, 24, 24], 1, "fail"),
        ("white text over the dark sibling", dark, [250, 249, 246], 1, "pass"),
        ("one word over a bright photograph", photo, [250, 249, 246], 1, "fail"),
        ("semitransparent heading", dark, [240, 240, 240], 0.25, "fail"),
        ("fully obscured glyphs", dark, [255, 255, 255], 1, "unmeasured"),
    ]:
        alpha = glyph * op if name != "fully obscured glyphs" else glyph * 0

        def paint(color):
            return np.round(background * (1 - alpha) + np.asarray(color) * alpha).astype(np.uint8)
        frames = [paint(fg), background, paint([0, 0, 0]), paint([255, 255, 255])]
        row = {"rects": [[0, 0, 192, 42]], "opacity": op, "largeHeading": True, "control": False}
        result = read_run(frames, row, (1, 1))
        if result["status"] != want:
            raise AssertionError(f"{name}: {result}")
        if name == "white text over the dark sibling":
            expected = contrast(luminance(np.asarray(fg)), luminance(dark[0, 0]))
            if abs(result["ratio"] - expected) > 0.1:
                raise AssertionError(f"antialiased text: {result['ratio']} vs {expected}")
        print(f"{name}: {result['status']} {result.get('ratio', '')}")
    return 0


def browser(session, *args):
    command = ["opencli", "browser", *args, "--session", session, "--window", "foreground"]
    p = subprocess.run(command, capture_output=True, text=True, timeout=100)
    for line in reversed(p.stdout.splitlines()):
        if line.startswith("{"):
            reply = json.loads(line)
            if reply.get("ok"):
                return reply
            raise RuntimeError(f"OpenCLI {args[0]} failed: {reply.get('error')}")
    raise RuntimeError(f"OpenCLI {args[0]} exited {p.returncode} without a response")


def measure_page(args, folder, target):
    exe = shutil.which("opencli")
    if not exe:
        raise RuntimeError("opencli is missing from PATH")
    package = next(path for path in Path(exe).resolve().parents if (path / "package.json").is_file()
                   and json.loads((path / "package.json").read_text()).get("name") == "@jackwener/opencli")
    module = json.loads((package / "package.json").read_text())["exports"]["./browser/page"]
    subprocess.run(["node", str(Path(__file__).with_name("contrast-frames.mjs")), str(package / module),
                    args.session, target, str(args.width or 0), str(args.height or 0),
                    ",".join(args.selector), str(folder)], check=True)
    data = json.loads((folder / "rectangles.json").read_text())
    readings, unmeasured, hidden = [], [], []
    srgb = ImageCms.createProfile("sRGB")
    for group in data["groups"]:
        unmeasured.extend(group["skipped"])
        hidden.extend(group["hidden"])
        if not group["group"]:
            continue
        frames = []
        for state in ("normal", "hidden", "black", "white"):
            with Image.open(folder / f"{group['frame']}-{state}.png") as im:
                pixels = im.convert("RGB")
                if profile := im.info.get("icc_profile"):
                    embedded = ImageCms.ImageCmsProfile(io.BytesIO(profile))
                    pixels = ImageCms.profileToProfile(pixels, embedded, srgb, outputMode="RGB")
                frames.append(np.asarray(pixels))
        if len({im.shape for im in frames}) != 1:
            raise ValueError("The viewport changed between screenshots")
        h, w = frames[0].shape[:2]
        scale = w / group["viewport"][0], h / group["viewport"][1]
        for run in group["group"]:
            result = {"text": run["text"], "tag": run["tag"], "frame": group["frame"], "rects": run["rects"],
                      **read_run(frames, run, scale)}
            (unmeasured if result["status"] == "unmeasured" else readings).append(result)
    return {"path": data["path"], "innerWidth": data["width"], "innerHeight": data["height"],
            "textRuns": data["total"], "readings": readings, "unmeasured": unmeasured, "hidden": hidden,
            "findings": [r for r in readings if r["status"] == "fail"]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--width", type=int, help="CSS viewport width (existing width with --current)")
    parser.add_argument("--height", type=int, help="CSS viewport height (existing height with --current)")
    parser.add_argument("--base", default="https://metal-divider.com")
    parser.add_argument("--pages", nargs="+")
    parser.add_argument("--out", type=Path, default=Path("/tmp/md-contrast"))
    parser.add_argument("--session", help="existing OpenCLI session, kept open after measurement")
    parser.add_argument("--tab", default="", help="OpenCLI target ID when the session has several tabs")
    parser.add_argument("--current", action="store_true", help="preserve the current page and open controls")
    parser.add_argument("--selector", action="append", help="CSS selector for text runs, repeatable")
    parser.add_argument("--keep-frames", action="store_true", help="keep the four PNGs and rectangles for each view")
    parser.add_argument("--self-check", action="store_true")
    args = parser.parse_args()
    if args.self_check:
        return self_check()
    if args.current and (not args.session or args.pages):
        parser.error("--current needs an existing --session and uses its current page")
    if any(value is not None and value <= 0 for value in (args.width, args.height)):
        parser.error("Viewport dimensions must be positive")
    args.selector = args.selector or ["main, header, footer"]
    if args.current:
        paths = [None]
    else:
        from narrow_viewport import PAGES
        paths = args.pages or [path for _, path in PAGES]
        args.width, args.height = args.width or 1440, args.height or 920
    owned = not args.session
    args.session = args.session or f"md-pixel-{os.getpid()}"
    args.out.mkdir(parents=True, exist_ok=True)
    results = []
    try:
        for index, path in enumerate(paths):
            try:
                route = ["--tab", args.tab] if args.tab else []
                target = args.tab
                if path is not None:
                    opened = browser(args.session, "open", args.base.rstrip("/") + path, *route)
                    target = opened.get("data", {}).get("page") or target
                    browser(args.session, "wait", "selector", "body", *route)
                with tempfile.TemporaryDirectory(prefix="md-ink-") as tmp:
                    folder = Path(tmp)
                    entry = measure_page(args, folder, target)
                    if args.keep_frames:
                        dest = args.out / f"{index:02d}-{entry['path'].strip('/').replace('/', '-') or 'home'}"
                        shutil.copytree(folder, dest, dirs_exist_ok=True)
                results.append(entry)
                print(f"{entry['path']} {entry['innerWidth']}×{entry['innerHeight']}  "
                      f"{len(entry['readings'])} measured, {len(entry['findings'])} low, "
                      f"{len(entry['unmeasured'])} unmeasured", flush=True)
            except (OSError, ValueError, RuntimeError, subprocess.SubprocessError) as exc:
                results.append({"path": path, "error": str(exc)})
                print(f"{path or 'current page'}: {exc}", flush=True)
    finally:
        if owned:
            browser(args.session, "close")
    (args.out / "contrast.json").write_text(json.dumps(results, ensure_ascii=False, indent=2))
    return int(any(row.get("error") or not row.get("readings") or row["findings"] or row["unmeasured"]
                   for row in results))


if __name__ == "__main__":
    raise SystemExit(main())
