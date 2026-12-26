#!/usr/bin/env python3
"""Re-take the admin screenshots of the /guide topics.

    python3 scripts/screenshots/shoot.py            # every shot
    python3 scripts/screenshots/shoot.py search-log # only shots whose name contains this

Dev-only (scripts/ is export-ignore). Python 3 stdlib, Google Chrome and
`cwebp` (brew install webp). Nothing in the repo is touched except the
.webp files the shots write: the site runs from a throw-away copy in a temp
dir with a fresh database, one test admin (admin@example.test, random
password never printed), demo data for the logs, English admin, light theme.
See scripts/screenshots/README.md for the shot list.
"""
import base64, json, os, re, secrets, shutil, socket, struct, subprocess
import sys, tempfile, time, urllib.parse, urllib.request

REPO = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
GUIDE = os.path.join(REPO, 'site', 'content', 'pages', 'guide')
CHROME = os.environ.get('CHROME', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
PORT = int(os.environ.get('SHOT_PORT', '8097'))
CDP_PORT = int(os.environ.get('SHOT_CDP_PORT', '9337'))
BASE = f'http://localhost:{PORT}'
W, H = 1440, 900          # viewport (CSS px); full-window shots are 1440 px wide
MAX_W = 1600              # clipped shots are taken at 2× and kept ≤ 1600 px wide

# name, topic folder, url, options — see README.md
SHOTS = [
    ('admin-dashboard',        'admin',             '/admin', {'do': 'recent', 'wait': 1.5}),
    ('admin-dashboard-adjust', 'admin',             '/admin/dashboard/edit?for=everyone', {'do': 'adjust', 'clip': ['#dashboard-scopes', '[data-list=actions]', '[data-list=boxes]', '[data-add=boxes]']}),
    ('admin-page-tree',        'admin',             '/admin/pages', {}),
    ('admin-page-editor',      'admin',             '/admin/pages/catalog/desk-lamp/edit', {}),
    ('admin-files-used-by',    'admin',             '/admin/pages/catalog/desk-lamp/edit', {'clip': ['#page-files', '#used-by']}),
    ('admin-quick-search',     'admin',             '/admin/pages', {'do': 'quick_search'}),
    ('admin-edit-conflict',    'admin',             '/admin/pages/guide/typography/edit', {'do': 'conflict', 'clip': ['.edit-head', '.edit-conflict', '#page-title'], 'top': True}),
    ('admin-profile-dark',     'admin',             '/admin/profile', {'do': 'dark'}),
    ('editor-layout-product',  'editor-layout',     '/admin/pages/catalog/desk-lamp/edit', {}),
    ('editor-layout-details',  'editor-layout',     '/admin/pages/catalog/desk-lamp/edit#tab-details', {}),
    ('editor-layout-add-block','editor-layout',     '/admin/pages/work/edit', {'do': 'add_block', 'clip': ['.builder-head', '#block-add-menu']}),
    ('page-builder-layout',    'page-builder',      '/admin/pages/guide/page-builder/edit', {'clip': ['.block-item.is-layout']}),
    ('editor-layout-person',   'editor-layout',     '/admin/collections/people/ada-novak/edit', {}),
    ('streams-records',        'streams',           '/admin/pages?view=streams&stream=%2Fblog', {}),
    ('streams-categories-picker', 'streams',        '/admin/pages/blog/editing-basics/edit', {'do': 'chips', 'clip': ['fieldset.page-fields', '.chip-listbox']}),
    ('admin-menu-group',       'admin-menu-groups', '/admin/groups/catalog', {}),
    ('collections-list',       'collections',       '/admin/collections/people', {}),
    ('seo-preview',            'seo',               '/admin/pages/catalog/desk-lamp/edit#tab-seo', {'clip': ['#plugin-fields-seo-seo', '.seo-preview'], 'wait': 1.5}),
    ('search-log',             'search',            '/admin/search-log?days=30', {}),
    ('queries-used-by',        'queries',           '/admin/collections/blog-categories/news/edit', {}),
    ('redirects-rules',        'redirects',         '/admin/redirects', {}),
    ('redirects-rule-form',    'redirects',         '/admin/redirects?edit=93aa1952cd#rule-form', {'clip': ['#rule-form']}),   # /docs/{path*}
    ('redirects-404',          'redirects',         '/admin/redirects/404', {}),
    ('redirects-404-path',     'redirects',         '/admin/redirects/404?q=%2Fblog%2Fediting-basic', {'clip': ['.redirects-filter', '.r404-scroll']}),
    ('analytics-traffic',      'analytics',         '/admin/analytics?period=90d', {}),
    ('analytics-widget',       'analytics',         '/admin', {'clip': ['#widget-analytics-traffic']}),
    ('tasks-run',              'tasks',             '/admin/tasks/content-report', {'do': 'run_task'}),
    ('plugins-settings',       'plugins',           '/admin/seo/settings', {}),
    ('media-image-defaults',   'media',             '/admin/pages/guide/media/edit', {'do': 'lightbox', 'wait': 1.0}),
    # Last: it saves the page.
    ('admin-history',          'admin',             '/admin/pages/blog/editing-basics/edit', {'do': 'history'}),
]


# ── Minimal Chrome DevTools Protocol client (stdlib websocket) ──────────────
class CDP:
    def __init__(self, url):
        u = urllib.parse.urlparse(url)
        self.s = socket.create_connection((u.hostname, u.port))
        key = base64.b64encode(os.urandom(16)).decode()
        self.s.sendall((f'GET {u.path} HTTP/1.1\r\nHost: {u.hostname}:{u.port}\r\nUpgrade: websocket\r\n'
                        f'Connection: Upgrade\r\nSec-WebSocket-Key: {key}\r\nSec-WebSocket-Version: 13\r\n\r\n').encode())
        buf = b''
        while b'\r\n\r\n' not in buf:
            buf += self.s.recv(1)
        if b' 101 ' not in buf.split(b'\r\n')[0]:
            raise RuntimeError('websocket handshake failed: ' + buf.decode(errors='replace'))
        self.n = 0

    def _send(self, text):
        data = text.encode()
        head = bytes([0x81])
        n = len(data)
        head += bytes([0x80 | n]) if n < 126 else (bytes([0x80 | 126]) + struct.pack('>H', n) if n < 65536 else bytes([0x80 | 127]) + struct.pack('>Q', n))
        mask = os.urandom(4)
        self.s.sendall(head + mask + bytes(b ^ mask[i % 4] for i, b in enumerate(data)))

    def _exact(self, n):
        out = b''
        while len(out) < n:
            chunk = self.s.recv(n - len(out))
            if not chunk:
                raise RuntimeError('websocket closed')
            out += chunk
        return out

    def _recv(self):
        msg = b''
        while True:
            b1, b2 = self._exact(2)
            n = b2 & 0x7f
            if n == 126:
                n = struct.unpack('>H', self._exact(2))[0]
            elif n == 127:
                n = struct.unpack('>Q', self._exact(8))[0]
            msg += self._exact(n)
            if b1 & 0x80:
                return msg.decode()

    def call(self, method, **params):
        self.n += 1
        self._send(json.dumps({'id': self.n, 'method': method, 'params': params}))
        while True:
            m = json.loads(self._recv())
            if m.get('id') == self.n:
                if 'error' in m:
                    raise RuntimeError(f'{method}: {m["error"]}')
                return m.get('result', {})

    def js(self, expr):
        r = self.call('Runtime.evaluate', expression=expr, returnByValue=True, awaitPromise=True)
        if 'exceptionDetails' in r:
            raise RuntimeError('JS error: ' + json.dumps(r['exceptionDetails'])[:400])
        return r.get('result', {}).get('value')

    def go(self, url):
        self.call('Page.navigate', url=url if url.startswith('http') else BASE + url)
        self.settle()

    def settle(self, extra=0.6):
        time.sleep(0.3)
        for _ in range(100):
            try:
                if self.js('document.readyState') == 'complete':
                    break
            except RuntimeError:
                pass
            time.sleep(0.1)
        time.sleep(extra)


# ── Throw-away site ──────────────────────────────────────────────────────────
def prepare_site():
    tmp = tempfile.mkdtemp(prefix='station0-shots-')
    site = os.path.join(tmp, 'site-copy')
    ignore = shutil.ignore_patterns('.git', 'sessions', 'scripts', '.stats', '.claude', 'writable', 'thumb', '.env')
    shutil.copytree(REPO, site, ignore=ignore, symlinks=False)
    for d in ('writable/cache', 'writable/sessions', 'writable/logs'):
        os.makedirs(os.path.join(site, d), exist_ok=True)
    env = open(os.path.join(REPO, '.env.example')).read()
    env = re.sub(r'(?m)^BASE_URL=.*$', f'BASE_URL={BASE}', env)
    env = re.sub(r'(?m)^ADMIN_LOCALE=.*$', 'ADMIN_LOCALE=en', env)
    env = re.sub(r'(?m)^DEBUG=.*$', 'DEBUG=false', env)
    open(os.path.join(site, '.env'), 'w').write(env)
    cfg = os.path.join(site, 'site', 'config.php')
    c = open(cfg).read()
    c = c.replace('// "search" => ["log" => true, "logDays" => 365],', '"search" => ["log" => true, "logDays" => 365],')
    open(cfg, 'w').write(c)
    password = 'Shot-' + secrets.token_urlsafe(18)
    p = subprocess.run(['php', 'vendor/bin/console', 'user:create', 'admin', 'admin@example.test', 'admin'],
                       cwd=site, input=f'{password}\n{password}\n', text=True, capture_output=True)
    if p.returncode:
        sys.exit('user:create failed: ' + p.stderr)
    return tmp, site, password


# What a visitor's browser sends: the search log leaves out tools (station0 ≥ 0.60.18).
BROWSER = {
    'User-Agent': 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    'Accept-Language': 'en',
}


def get(path, referer=None):
    req = urllib.request.Request(BASE + path, headers=BROWSER | ({'Referer': referer} if referer else {}))
    try:
        urllib.request.urlopen(req, timeout=20).read()
    except urllib.error.HTTPError:
        pass


def seed(site):
    """Demo data for the search log, Traffic and the 404 log (test data only)."""
    for q, n in [('lamp', 9), ('chair', 6), ('blog', 4), ('collections', 3), ('wallpaper', 3), ('opening hours', 2), ('price list', 2)]:
        for _ in range(n):
            get('/search?q=' + urllib.parse.quote(q))
    # The demo's own seed, as a new site gets it from create-project: two
    # years of traffic and a 404 log with clusters, referrers and history.
    p = subprocess.run(['php', 'vendor/bin/console', 'task:run', 'demo-stats', '--replace'],
                       cwd=site, capture_output=True, text=True)
    if p.returncode:
        sys.exit('demo-stats failed: ' + (p.stdout + p.stderr)[-2000:])
    # Hits of the demo rules for the Rules tab — after demo-stats, whose --replace empties them.
    for path, n in [('/history', 14), ('/docs/media', 6), ('/blog/2024/editing-basics', 3), ('/about', 2), ('/old-offer', 1)]:
        for _ in range(n):
            get(path)


# ── Shots ────────────────────────────────────────────────────────────────────
def login(cdp, password):
    cdp.go('/admin/login')
    cdp.js("document.querySelector('input[type=text],input[name=username],input[name=email]').value = 'admin'")
    cdp.js(f"document.querySelector('input[type=password]').value = {json.dumps(password)}")
    cdp.js("document.querySelector('form').submit()")
    cdp.settle()
    if '/login' in cdp.js('location.pathname'):
        sys.exit('login failed')


def clip_of(cdp, selectors, pad=16):
    r = cdp.js('(() => { const s = %s; let x1=1e9,y1=1e9,x2=0,y2=0;'
               ' for (const q of s) for (const e of document.querySelectorAll(q)) { const b = e.getBoundingClientRect();'
               ' if (!b.width) continue; x1=Math.min(x1,b.left+scrollX); y1=Math.min(y1,b.top+scrollY);'
               ' x2=Math.max(x2,b.right+scrollX); y2=Math.max(y2,b.bottom+scrollY); }'
               ' return x2 ? [x1,y1,x2,y2] : null; })()' % json.dumps(selectors))
    if not r:
        raise RuntimeError(f'nothing matches {selectors}')
    x1, y1, x2, y2 = max(0, r[0] - pad), max(0, r[1] - pad), r[2] + pad, r[3] + pad
    w = x2 - x1
    return {'x': x1, 'y': y1, 'width': w, 'height': y2 - y1, 'scale': min(2, MAX_W / w)}


def act(cdp, what, site):
    if what == 'quick_search':
        cdp.js("document.querySelector('[data-qs-open]').click()")
        time.sleep(0.4)
        cdp.js("(() => { const i = document.querySelector('#quick-search input'); i.value = 'lamp';"
               " i.dispatchEvent(new Event('input', {bubbles: true})); })()")
        time.sleep(1.2)
    elif what == 'add_block':
        # The builder header's own Add block button (≥ 0.19.1 opens the menu under it).
        cdp.js("(document.querySelector('.builder-add-top') || document.querySelector('.block-add-toggle')).scrollIntoView({block: 'center'})")
        cdp.js("(document.querySelector('.builder-add-top') || document.querySelector('.block-add-toggle')).click()")
        time.sleep(0.5)
    elif what == 'dark':
        cdp.js("document.querySelector('input[name=theme][value=dark]').click()")
        cdp.settle()
        if cdp.js("document.documentElement.dataset.theme") != 'dark':
            cdp.js("document.querySelector('[data-theme-form]').submit()")
            cdp.settle()
    elif what == 'conflict':
        # Someone else changes the file while the form is open, then we save.
        f = os.path.join(site, 'site', 'content', 'pages', 'guide', 'typography', 'topic.txt')
        t = open(f).read()
        open(f, 'w').write(t.replace('Title: Typography', 'Title: Typography and languages', 1))
        cdp.js("(() => { const t = document.querySelector('#page-title'); t.value = 'Typography rules';"
               " t.dispatchEvent(new Event('input', {bubbles: true})); })()")
        time.sleep(0.3)
        cdp.js("document.querySelector('#save-btn').disabled = false; document.querySelector('#save-btn').click()")
        cdp.settle()
    elif what == 'lightbox':
        # Enlarge on the first gallery row: the image + its _media.yaml defaults panel (≥ 0.49).
        cdp.js("(() => { const z = document.querySelector('.img-thumb-zoom'); z.scrollIntoView({block: 'center'}); z.click(); })()")
        time.sleep(0.8)
    elif what == 'chips':
        # Type-ahead picker of the article's categories (multiple select, ≥ 0.54): "be" typed.
        cdp.js("(() => { const i = document.querySelector('.chip-select[data-multi-field=categories] .chip-input');"
               " i.scrollIntoView({block: 'center'}); i.focus(); i.value = 'be';"
               " i.dispatchEvent(new Event('input', {bubbles: true})); })()")
        time.sleep(0.5)
    elif what == 'history':
        # Two saves with another title, then the History screen (≥ 0.61).
        for title in ('Editing in a nutshell', 'Editing basics for new authors'):
            cdp.js("(() => { const t = document.querySelector('#page-title'); t.value = %s;"
                   " t.dispatchEvent(new Event('input', {bubbles: true}));"
                   " const b = document.querySelector('#save-btn'); b.disabled = false; b.click(); })()" % json.dumps(title))
            cdp.settle()
        cdp.go(cdp.js("document.querySelector('a[href*=\"/history\"]').href"))
    elif what == 'recent':
        # Something for "Continue where you left off": two saves without a change of meaning.
        for path in ('blog/editing-basics', 'catalog/desk-lamp'):
            cdp.go(f'/admin/pages/{path}/edit')
            cdp.js("(() => { const b = document.querySelector('#save-btn'); b.disabled = false; b.click(); })()")
            time.sleep(0.8)
            cdp.settle()
        cdp.go('/admin')
        for _ in range(40):
            if not cdp.js("!!document.querySelector('.dashboard-widget-body.is-loading')"):
                break
            time.sleep(0.25)
    elif what == 'adjust':
        # Most read for the blog, added like an admin would; never saved.
        cdp.js("(() => { const row = document.querySelector('[data-add=boxes]');"
               " row.querySelector('option[data-box=\"analytics:most-read\"]').selected = true; row.querySelector('button').click();"
               " const s = document.querySelector('[data-box=\"analytics:most-read\"] [data-setting=stream]'); s.value = '/blog';"
               " s.dispatchEvent(new Event('change', {bubbles: true})); document.activeElement.blur(); })()")
        # Leave a few tiles out, so the picture stays short.
        for box in ('core:drafts', 'core:upcoming', 'redirects:404-trend'):
            cdp.js("document.querySelector('.dash-tile[data-box=%s] [data-remove]').click()" % json.dumps(box))
        cdp.js('document.activeElement.blur()')
        time.sleep(0.4)
    elif what == 'run_task':
        cdp.js("document.querySelector('form[action$=\"/run\"] button[type=submit]').click()")
        cdp.settle()
        for _ in range(40):
            if not cdp.js("!!document.querySelector('.task-running, [data-run-status=running], [data-run-status=queued]')"):
                break
            time.sleep(0.5)
        cdp.go(cdp.js('location.href'))


def undo(cdp, what):
    if what == 'dark':
        cdp.js("document.querySelector('input[name=theme][value=system]').click()")
        cdp.settle()


def shoot(cdp, name, folder, url, opt, site):
    cdp.go(url)
    if opt.get('do'):
        act(cdp, opt['do'], site)
    if opt.get('wait'):
        time.sleep(opt['wait'])
    if opt.get('scroll'):
        cdp.js(f"document.querySelector({json.dumps(opt['scroll'])}).scrollIntoView({{block: 'start'}})")
        time.sleep(0.3)
    if opt.get('top'):
        cdp.js('scrollTo(0, 0)')
    if opt.get('clip'):
        clip = clip_of(cdp, opt['clip'])
        shot = cdp.call('Page.captureScreenshot', format='png', clip=clip, captureBeyondViewport=True)
    else:
        cdp.js('scrollTo(0, 0)') if not opt.get('scroll') else None
        shot = cdp.call('Page.captureScreenshot', format='png')
    if opt.get('do'):
        undo(cdp, opt['do'])
    png = os.path.join(tempfile.gettempdir(), f'{name}.png')
    open(png, 'wb').write(base64.b64decode(shot['data']))
    out = os.path.join(GUIDE, folder, f'{name}.webp')
    subprocess.run(['cwebp', '-quiet', '-q', '80', '-m', '6', png, '-o', out], check=True)
    os.remove(png)
    print(f'{os.path.getsize(out) // 1024:4d} kB  {os.path.relpath(out, REPO)}')


def main():
    only = sys.argv[1:]
    for tool in ('php', 'cwebp'):
        if not shutil.which(tool):
            sys.exit(f'{tool} not found')
    tmp, site, password = prepare_site()
    server = subprocess.Popen(['php', '-S', f'localhost:{PORT}', '-t', 'public', 'public/index.php'],
                              cwd=site, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    chrome = None
    try:
        time.sleep(1)
        subprocess.run(['php', 'vendor/bin/console', 'cache:clear'], cwd=site, capture_output=True)
        get('/')  # runs the plugin migrations
        seed(site)
        chrome = subprocess.Popen([CHROME, '--headless=new', f'--remote-debugging-port={CDP_PORT}',
                                   f'--user-data-dir={tmp}/chrome', '--lang=en-US', '--accept-lang=en-US,en',
                                   '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
                                   '--use-mock-keychain', '--password-store=basic',  # never ask for the user's keychain
                                   f'--window-size={W},{H}', 'about:blank'],
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(50):
            try:
                urllib.request.urlopen(f'http://127.0.0.1:{CDP_PORT}/json/version', timeout=1)
                break
            except OSError:
                time.sleep(0.2)
        req = urllib.request.Request(f'http://127.0.0.1:{CDP_PORT}/json/new?about:blank', method='PUT')
        target = json.loads(urllib.request.urlopen(req).read())
        cdp = CDP(target['webSocketDebuggerUrl'])
        cdp.call('Page.enable')
        cdp.call('Emulation.setDeviceMetricsOverride', width=W, height=H, deviceScaleFactor=1, mobile=False)
        cdp.call('Emulation.setEmulatedMedia', features=[{'name': 'prefers-color-scheme', 'value': 'light'}])
        cdp.call('Emulation.setLocaleOverride', locale='en-US')
        # Quick-search shows ⌘K on a Mac and Ctrl K elsewhere; pin the Mac label.
        cdp.call('Emulation.setUserAgentOverride', userAgent=cdp.js('navigator.userAgent').replace('Headless', ''),
                 platform='MacIntel')
        login(cdp, password)
        for name, folder, url, opt in SHOTS:
            if only and not any(o in name for o in only):
                continue
            shoot(cdp, name, folder, url, opt, site)
    finally:
        if chrome:
            chrome.terminate()
        server.terminate()
        time.sleep(0.5)
        shutil.rmtree(tmp, ignore_errors=True)


if __name__ == '__main__':
    main()
