"""Run from the repository root with Playwright for Python and Chromium."""
from pathlib import Path
import os
import shutil
import subprocess
import tempfile

from playwright.sync_api import sync_playwright


def layout(page, context):
    failures = page.evaluate("""() => {
      const bad = [];
      const root = document.documentElement;
      if (root.scrollWidth > root.clientWidth + 1) bad.push('document');
      const nodes = document.querySelectorAll(
        '.es-form,.es-step,.es-sidebar,.es-progress,.es-actions,button,select,textarea,input,a,summary,.es-levels__stop'
      );
      for (const el of nodes) {
        const rect = el.getBoundingClientRect();
        if (rect.width < 5 || getComputedStyle(el).visibility === 'hidden') continue;
        if (el.matches('.es-skip,.es-visually-hidden')) continue;
        if (el.matches('.es-form,.es-step,.es-sidebar,.es-progress') && el.scrollWidth > el.clientWidth + 2)
          bad.push(el.className + ' overflow ' + el.scrollWidth + '/' + el.clientWidth);
        for (let box = el.parentElement; box; box = box.parentElement) {
          if (getComputedStyle(box).overflowX !== 'hidden') continue;
          const b = box.getBoundingClientRect();
          if (rect.left < b.left - 2 || rect.right > b.right + 2) {
            bad.push((el.name || el.className) + ' clipped by ' + box.className);
            break;
          }
        }
      }
      return bad;
    }""")
    assert not failures, (context, failures)


def load(page, folder, name):
    page.goto("about:blank")
    page.set_content((folder / (name + ".html")).read_text(encoding="utf-8"))


def check_progress(page, context):
    aligned = page.locator(".es-progress__step").evaluate_all("""rows => {
      const near = (a, b) => Math.abs(a - b) < 0.1;
      const mobile = getComputedStyle(rows[0].parentNode).flexDirection === 'row';
      return rows.every((row, i) => {
        const box = row.getBoundingClientRect();
        const disc = row.querySelector('.es-progress__number').getBoundingClientRect();
        const before = getComputedStyle(row, '::before');
        const after = getComputedStyle(row, '::after');
        if (mobile) return before.content === 'none' && after.content === 'none'
          && near(disc.left + disc.width / 2, box.left + box.width / 2);
        const centered = line => near(box.left + parseFloat(line.left)
          + parseFloat(line.width) / 2, disc.left + disc.width / 2);
        return (i === 0 ? before.content === 'none' :
          centered(before) && near(rows[i-1].getBoundingClientRect().bottom, box.top)
          && near(box.top + parseFloat(before.top) + parseFloat(before.height), disc.top))
          && (i === rows.length - 1 ? after.content === 'none' :
          centered(after) && near(box.bottom - parseFloat(after.bottom) - parseFloat(after.height), disc.bottom));
      });
    }""")
    assert aligned, (*context, "step connector alignment")


def exercise(page, folder, width):
    page.set_viewport_size({"width": width, "height": 844})
    context = (folder.name, width)
    for name in ("login", "expired", "reset", "consent", "done", "empty", "saved"):
        load(page, folder, name)
        layout(page, (*context, name))
        if name == "login":
            button = page.locator("[data-toggle-password]")
            button.focus()
            page.keyboard.press("Space")
            assert button.inner_text().strip() == ("Masquer" if folder.name == "fr" else "Hide")
            assert page.locator("#password").get_attribute("type") == "text"
            page.keyboard.press("Space")
            assert page.locator("#password").get_attribute("type") == "password"
            page.click(".es-forgotten summary")
            layout(page, (*context, "forgotten"))
        if name == "done":
            page.locator(".es-tabs__input").first.focus()
            page.keyboard.press("ArrowRight")
            assert page.locator(".es-tabs__input").nth(1).is_checked()
            assert page.locator(".es-tabs__panel").nth(1).is_visible()
            page.click(".es-first summary")
            assert page.locator(".es-first input").count() == 3
            layout(page, (*context, "first use"))
        if name in ("empty", "saved"):
            expected = "overview" if name == "empty" else "access"
            assert page.locator(".is-current").get_attribute("id") == expected

    load(page, folder, "settings")
    for section in ("overview", "access", "agents", "rules", "sending", "alerts", "mailbox", "owner", "diagnostics", "update"):
        if page.is_visible(".es-section-picker"):
            page.select_option(".es-section-picker", section)
        else:
            page.click(f'[data-section="{section}"]')
        page.wait_for_selector(f"#{section}.is-current")
        layout(page, (*context, section))
        if page.is_visible(".es-section-picker"):
            title = page.locator(f"#{section}-title")
            assert title.evaluate("""el => el.offsetHeight <= parseFloat(getComputedStyle(el).lineHeight) + 1
                && el.scrollWidth <= el.clientWidth + 1"""), (*context, section, "mobile title")
        if section == "access":
            for value in ("deny", "approve"):
                page.locator(f'button[value="{value}"]').click(trial=True)
            page.click(".es-decision summary")
            layout(page, (*context, "details"))
        if section == "sending":
            page.click('[data-mode=dark]')
            assert page.is_visible(".es-preview__frame.is-dark")
            assert page.locator("#sending .es-preview__frame").evaluate("""frame =>
                frame.nextElementSibling.getBoundingClientRect().top - frame.getBoundingClientRect().bottom >= 12
            """), (*context, "signature caption spacing")
            page.click(".es-advanced summary")
            page.fill("#signature", '<strong>Test</strong><img src="about:blank"><style>p{color:red}</style>')
            assert page.locator(".es-preview__frame strong").inner_text() == "Test"
            assert not page.locator(".es-preview__frame img,.es-preview__frame style").count()
            page.once("dialog", lambda dialog: dialog.accept())
            page.fill("#signature-simple", "One & two\n<Three>")
            assert page.input_value("#signature") == "One &amp; two<br>&lt;Three&gt;", repr(page.input_value("#signature"))
            layout(page, (*context, "signature"))
        if section == "diagnostics":
            page.click("#diagnostics summary")
            layout(page, (*context, "technical report"))
        if section == "alerts":
            page.click("#alerts .es-more summary")
            page.click("#alerts .es-cron summary")
            layout(page, (*context, "alert options"))
        if section == "rules":
            page.check('[name=scope][value=all]')
            page.fill("#recipients", "alex@example.org")
            assert page.is_checked('[name=scope][value=list]')
        if section == "agents":
            page.click(".es-revoke summary")
            layout(page, (*context, "disconnect"))
            page.click('label[data-level="2"]')
            assert page.is_checked("#access-draft")
    page.evaluate("history.back()")
    page.wait_for_selector("#diagnostics.is-current")
    page.evaluate("location.hash = 'access'")
    page.wait_for_selector("#access.is-current")
    page.wait_for_function("document.activeElement.id === 'access-title'")

    # Saving another form after a level change must not silently lose that edit.
    page.once("dialog", lambda dialog: dialog.dismiss())
    page.click('button[value="deny"]')
    assert page.is_checked("#access-draft")

    if width == 390:
        page.evaluate("Date.now = () => Number.MAX_SAFE_INTEGER")
        page.wait_for_selector('.es-decision button[value=approve]:disabled')
        assert page.is_disabled('.es-decision button[value=deny]')

    load(page, folder, "setup")
    # Only the navigation is simulated. PHP validation has separate tests.
    page.evaluate("window.fetch = async () => ({json: async () => ({ok:true})})")
    page.focus(".es-step--welcome [data-next]")
    page.keyboard.press("Enter")
    if width == 390:
        page.click(".es-step.is-current [data-back]")
        assert page.evaluate("document.activeElement.id") == "step-welcome-title"
        page.click(".es-step--welcome [data-next]")
    for step in ("code", "mailbox", "owner", "access", "recap"):
        page.wait_for_selector(f"#step-{step}.is-current, [data-step='{step}'].is-current")
        assert page.evaluate("document.activeElement.id") == f"step-{step}-title"
        layout(page, (*context, step))
        assert page.locator("[data-progress]").count() == 4
        check_progress(page, (*context, step))
        if step == "mailbox":
            page.fill("#email", "camille@example.com")
        if step == "owner":
            assert page.is_visible("[data-imap-ok]")
        if step == "access":
            assert page.is_checked("#access-draft")
            page.click("label[for=access-read]")
            assert page.is_checked("#access-read")
            selected = page.inner_text("label[for=access-read] .es-choice__title")
        if step == "recap":
            assert page.inner_text("[data-recap=access]") == selected
            assert not page.is_visible("#timezone")
            page.focus(".es-preferences summary")
            page.keyboard.press("Enter")
            assert page.is_visible("#timezone")
            assert page.input_value("input[name=name]") == ""
            layout(page, (*context, "preferences"))
            page.click(".es-recap [data-goto=mailbox]")
            page.fill("#email", "new@example.com")
            assert page.is_disabled("[data-progress=owner] button")
            assert page.locator("[data-imap-ok]").get_attribute("hidden") is not None
        else:
            page.click(".es-step.is-current [data-next]")


def enlarged_text(page, folder):
    for width in (320, 768, 1280):
        page.set_viewport_size({"width": width, "height": 844})
        for name in ("login", "consent", "done", "settings", "setup"):
            load(page, folder, name)
            page.add_style_tag(content="html { font-size: 200% !important }")
            if name == "setup":
                page.evaluate("window.fetch = async () => ({json: async () => ({ok:true})})")
                for step in ("welcome", "code", "mailbox", "owner", "access", "recap"):
                    page.wait_for_selector(f'[data-step="{step}"].is-current')
                    layout(page, (folder.name, width, step, "200%"))
                    if step != "recap":
                        page.click(".es-step.is-current [data-next]")
            elif name == "settings":
                for section in page.locator(".es-settings__section").evaluate_all("els => els.map(el => el.id)"):
                    page.evaluate("id => location.hash = id", section)
                    page.wait_for_selector(f"#{section}.is-current")
                    layout(page, (folder.name, width, section, "200%"))
            else:
                layout(page, (folder.name, width, name, "200%"))


def main():
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as pw:
        subprocess.run(["php", "tests/Browser/pages.php", tmp], check=True)
        browser = pw.chromium.launch(executable_path=os.getenv("CHROMIUM") or shutil.which("chromium"))
        errors = []
        for js in (False, True):
            page = browser.new_page(java_script_enabled=js, reduced_motion="reduce")
            page.set_default_timeout(3000)
            page.on("pageerror", lambda err: errors.append(str(err)))
            for lang in ("fr", "en"):
                folder = Path(tmp) / lang
                if js:
                    enlarged_text(page, folder)
                for width in (320, 360, 390, 430, 560, 561, 760, 768, 1280):
                    if js:
                        exercise(page, folder, width)
                    else:
                        page.set_viewport_size({"width": width, "height": 844})
                        for name in ("setup", "settings", "done", "consent"):
                            load(page, folder, name)
                            layout(page, (lang, width, name, "no JS"))
                            if name == "setup":
                                page.click(".es-preferences summary")
                                assert page.is_visible("#timezone")
                                assert page.is_visible(".es-submit button")
                            assert not page.locator("[data-js-only]:visible").count()
            page.close()
        browser.close()
        assert not errors, errors
        print("Browser checks passed for both languages at nine widths with and without JS.")


if __name__ == "__main__":
    main()
