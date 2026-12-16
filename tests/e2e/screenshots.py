"""Store screenshots: logs in to a local Nextcloud and captures the main views.

Usage: NC=http://localhost:8090 NC_USER=admin NC_LOGIN_PASS=... CAPSULE_SEALED=18 \
       CAPSULE_THEME=18 PUBLIC_THEME_TOKEN=... CONTRIB_THEME_URL=... \
       python3 tests/e2e/screenshots.py
"""
import os
import re
from pathlib import Path
from playwright.sync_api import sync_playwright

NC = os.environ.get("NC", "http://localhost:8090")
OUT = Path(__file__).resolve().parents[2] / "docs" / "screenshots"
OUT.mkdir(parents=True, exist_ok=True)

with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1440, "height": 900}, device_scale_factor=1, locale="de-DE")
    pg = ctx.new_page()
    pg.goto(f"{NC}/login")
    pg.fill("#user", os.environ.get("NC_USER", "admin"))
    pg.fill("#password", os.environ["NC_LOGIN_PASS"])
    pg.click("button[type=submit]")
    pg.wait_for_url("**/apps/**")

    def shot(path, name, wait=2500, action=None):
        pg.goto(f"{NC}/apps/chronos/#{path}")
        pg.wait_for_timeout(wait)
        if action:
            action()
        pg.screenshot(path=str(OUT / f"{name}.png"))
        print("saved", name)

    shot("/", "home")
    shot("/capsules", "capsules")
    shot(f"/capsules/{os.environ.get('CAPSULE_SEALED', '10')}", "capsule-sealed")
    shot("/films", "films")

    def unseal():
        pg.evaluate("window.confirm = () => true")
        pg.get_by_role("button", name="Kapsel öffnen").click()
        pg.wait_for_selector(".chronos-ceremony__hold")
        btn = pg.locator(".chronos-ceremony__hold").bounding_box()
        pg.mouse.move(btn["x"] + 20, btn["y"] + 10)
        pg.mouse.down()
        pg.wait_for_timeout(1400)
        pg.mouse.up()
        pg.wait_for_timeout(3200)
    if os.environ.get("CAPSULE_UNSEAL"):
        shot(f"/capsules/{os.environ['CAPSULE_UNSEAL']}", "unseal", action=unseal)

    # 1.6.0 occasion themes: detail hero + picker, new-capsule picker, public and guest pages
    if os.environ.get("CAPSULE_THEME"):
        shot(f"/capsules/{os.environ['CAPSULE_THEME']}", "capsule-occasion-wedding", wait=3200)

    def open_picker():
        btn = pg.get_by_role("button", name=re.compile(r"Neue Kapsel|New capsule", re.I))
        if btn.count():
            btn.first.click()
            pg.wait_for_timeout(700)
            picker = pg.locator(".chronos-occasion-picker")
            if picker.count():
                picker.first.scroll_into_view_if_needed()
                pg.wait_for_timeout(900)
    shot("/capsules", "capsules-new-picker", wait=1800, action=open_picker)

    if os.environ.get("PUBLIC_THEME_TOKEN"):
        pg.goto(f"{NC}/apps/chronos/s/{os.environ['PUBLIC_THEME_TOKEN']}")
        pg.wait_for_timeout(3200)
        pg.screenshot(path=str(OUT / "public-capsule-wedding.png"))
        print("saved public-capsule-wedding")

    if os.environ.get("CONTRIB_THEME_URL"):
        mctx = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="de-DE")
        mp = mctx.new_page()
        mp.goto(os.environ["CONTRIB_THEME_URL"])
        mp.wait_for_timeout(3200)
        mp.screenshot(path=str(OUT / "contribute-birthday-mobile.png"))
        print("saved contribute-birthday-mobile")
        mctx.close()
    b.close()
