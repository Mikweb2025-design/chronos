"""Store screenshots: logs in to a local Nextcloud and captures the main views.

Usage: NC=http://localhost:8090 NC_USER=admin NC_LOGIN_PASS=... CAPSULE_SEALED=10 CAPSULE_OPEN=9 \
       python3 tests/e2e/screenshots.py
"""
import os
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
    b.close()
