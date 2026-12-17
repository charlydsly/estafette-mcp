"""WebKitGTK 4.1 layout smoke test. Run with xvfb-run -a python3 tests/Browser/webkit.py."""
from pathlib import Path
import subprocess
import tempfile

import gi

gi.require_version("Gtk", "3.0")
gi.require_version("WebKit2", "4.1")
from gi.repository import GLib, Gtk, WebKit2


def check(view, jobs):
    loop = GLib.MainLoop()
    checked = []

    def result(browser, task, job):
        value = browser.evaluate_javascript_finish(task).to_string()
        if value != "ok":
            print(job, value)
            loop.quit()
            return
        checked.append(job)
        advance()

    def loaded(browser, event):
        if event != WebKit2.LoadEvent.FINISHED:
            return
        javascript = """(() => {
            if (innerWidth !== WIDTH) return 'width ' + innerWidth;
            if (document.documentElement.scrollWidth > innerWidth + 1) return 'overflow';
            const area = document.querySelector('.es-settings__section.is-current');
            if ('SECTION' && area?.id !== 'SECTION') return 'section ' + area?.id;
            const title = area?.querySelector('h2');
            if (title && innerWidth <= 390 && title.offsetHeight > parseFloat(getComputedStyle(title).lineHeight)+1)
                return title.textContent;
            return 'ok';
        })()""".replace("WIDTH", str(width)).replace("SECTION", section)
        browser.evaluate_javascript(javascript, -1, None, None, None, result, (folder.name, width, name, section))

    def advance():
        nonlocal folder, width, name, section
        if not jobs:
            loop.quit()
            return
        folder, width, name, section = jobs.pop(0)
        view.get_toplevel().resize(width, 844)
        html = (folder / (name + ".html")).read_text()
        uri = "https://example.org/" + name + "?view=" + str(len(jobs)) + ("#" + section if section else "")
        GLib.timeout_add(70, lambda: view.load_html(html, uri))

    folder = width = name = section = None
    count = len(jobs)
    view.connect("load-changed", loaded)
    GLib.timeout_add_seconds(90, loop.quit)
    advance()
    loop.run()
    assert len(checked) == count, len(checked)
    print("WebKitGTK layout checks passed:", count)


with tempfile.TemporaryDirectory() as tmp:
    subprocess.run(["php", "tests/Browser/pages.php", tmp], check=True)
    window = Gtk.Window()
    view = WebKit2.WebView.new_with_context(WebKit2.WebContext.new_ephemeral())
    window.add(view)
    window.show_all()
    sections = "overview access agents rules sending alerts mailbox owner diagnostics update".split()
    check(view, [(Path(tmp) / lang, w, name, section) for lang in ("fr", "en")
                 for w in (320, 390, 768, 1280)
                 for name in ("setup", "done", "login", "consent", "settings")
                 for section in (sections if name == "settings" else [""])])
