"""Opens the test pages in Safari through safaridriver and reports layout, script and keyboard faults.

Usage: python3 check.py mac|ios [simulator-id]
"""
import base64
import json
import os
import sys
import time
import urllib.error
import urllib.request

TARGET = sys.argv[1]
DRIVER = 'http://127.0.0.1:4444'
SITE = 'http://localhost:8080'
ELEMENT = 'element-6066-11e4-a52e-4f735466cecf'
TAB, ENTER = '\ue004', '\ue007'
SHOTS = os.path.join('shots', TARGET)
failures = []
results = []


def call(method, path, body=None):
    data = None if body is None else json.dumps(body).encode()
    request = urllib.request.Request(DRIVER + path, data, {'Content-Type': 'application/json'}, method=method)
    try:
        with urllib.request.urlopen(request, timeout=300) as response:
            return json.load(response)['value']
    except urllib.error.HTTPError as error:
        raise RuntimeError(error.read().decode()[:600]) from None


def check(ok, label):
    results.append(('PASS ' if ok else 'FAIL ') + label)
    print(results[-1], flush=True)
    if not ok:
        failures.append(label)
        print('     page:', js('''
            const content = document.querySelector('.entry-content');
            return {
                content: content ? content.innerHTML.replace(/<svg[\\s\\S]*?<\\/svg>/g, '').replace(/\\s+/g, ' ').slice(0, 900) : null,
                scripts: [...document.scripts].map((s) => s.src).filter((s) => /aegis|modal/.test(s)),
                errors: window.aegisErrors,
            };
        '''), flush=True)


capabilities = {'browserName': 'safari'}
if TARGET == 'ios':
    capabilities.update({'platformName': 'iOS', 'safari:useSimulator': True, 'safari:deviceType': 'iPhone'})

    capabilities['safari:deviceUDID'] = sys.argv[2]

for attempt in range(3):
    try:
        session = call('POST', '/session', {'capabilities': {'alwaysMatch': capabilities}})
        break
    except RuntimeError as error:
        print('Session attempt failed:', error, flush=True)
        if attempt == 2:
            raise
        time.sleep(30)
base = '/session/' + session['sessionId']
print('Browser:', json.dumps(session['capabilities']), flush=True)
os.makedirs(SHOTS, exist_ok=True)


def js(script, *args):
    return call('POST', base + '/execute/sync', {'script': script, 'args': list(args)})


def key(value):
    call('POST', base + '/actions', {'actions': [{'type': 'key', 'id': 'keys', 'actions': [
        {'type': 'keyDown', 'value': value}, {'type': 'keyUp', 'value': value}]}]})
    time.sleep(0.3)


def click(selector):
    """Clicks the first element matching the selector."""
    found = call('POST', base + '/element', {'using': 'css selector', 'value': selector})
    call('POST', base + '/element/' + found[ELEMENT] + '/click', {})
    time.sleep(1)


def tap(selector, worked, label):
    """Taps as a user would. If nothing happens, records where the tap landed and clicks by script."""
    js('''window.aegisHit = null; addEventListener('click', (event) => {
        window.aegisHit = event.target.tagName + '.' + String(event.target.className).slice(0, 50);
    }, { capture: true, once: true });''')
    try:
        click(selector)
    except RuntimeError as error:
        print('     tap failed:', error, flush=True)
    if js(worked):
        return
    hit = js('return window.aegisHit')
    js('document.querySelector(arguments[0]).click()', selector)
    time.sleep(1)
    outcome = 'worked' if js(worked) else 'did nothing either'
    results.append(f'NOTE {label}: the tap did nothing (click event: {hit}); a script click {outcome}')
    print(results[-1], flush=True)


def shot(name):
    with open(os.path.join(SHOTS, name + '.png'), 'wb') as image:
        image.write(base64.b64decode(call('GET', base + '/screenshot')))


def visit(path, name):
    call('POST', base + '/url', {'url': SITE + path})
    time.sleep(2)
    over = js('return document.documentElement.scrollWidth - document.documentElement.clientWidth')
    errors = js('return window.aegisErrors || ["collector missing"]')
    check(over <= 0, f'{name}: no sideways scrolling (extra {over}px)')
    check(not errors, f'{name}: no script errors {errors}')
    shot(name)


def dialog_state():
    return js('''
        const dialog = [...document.querySelectorAll('.aegis-modal')].find((d) => !d.hidden);
        if (!dialog) return null;
        const box = dialog.querySelector('.aegis-modal__container').getBoundingClientRect();
        const active = document.activeElement;
        return {
            fits: box.left >= -1 && box.right <= innerWidth + 1,
            inside: dialog.contains(active),
            focus: active.tagName + ' ' + (active.getAttribute('aria-label') || active.textContent.trim()).slice(0, 30),
        };
    ''')


def tab_through(name):
    seen = []
    for _ in range(5):
        key(TAB)
        state = dialog_state()
        seen.append(state['focus'] if state and state['inside'] else 'OUTSIDE ' + str(state and state['focus']))
    print(f'     {name} focus order: {seen}', flush=True)
    return seen


try:
    if TARGET == 'mac':
        call('POST', base + '/window/rect', {'width': 1280, 'height': 900})

    for path, name in (('/', 'home'), ('/content/', 'content'), ('/?s=zzzz', 'search'), ('/?p=999999', 'not-found')):
        visit(path, name)

    # Timed triggers need Aegis Pro, so without it the banner has a button.
    visit('/cookie/', 'cookie')
    js('document.querySelector(".aegis-modal-trigger")?.click()')
    time.sleep(1)
    state = dialog_state()
    check(bool(state) and state['fits'], f'cookie banner opens and fits {state}')
    if state:
        shot('cookie-open')
        order = tab_through('cookie')
        if TARGET == 'mac':
            check(not any(item.startswith('OUTSIDE') for item in order), 'cookie banner keeps focus inside')
            check(any(item.startswith('A ') for item in order), 'cookie banner links are reachable by Tab')

    visit('/modal/', 'modal')
    for index in (0, 1):
        js('document.querySelectorAll(".aegis-modal-trigger")[arguments[0]].focus()', index)
        if TARGET == 'mac':
            key(ENTER)
        else:
            js('document.querySelectorAll(".aegis-modal-trigger")[arguments[0]].click()', index)
        time.sleep(1)
        state = dialog_state()
        check(bool(state) and state['fits'] and state['inside'], f'modal {index + 1} opens, fits and takes focus {state}')
        if not state:
            continue
        shot(f'modal-{index + 1}')
        if TARGET == 'mac':
            order = tab_through(f'modal {index + 1}')
            check(not any(item.startswith('OUTSIDE') for item in order), f'modal {index + 1} keeps focus inside')
        js('[...document.querySelectorAll(".aegis-modal")].find((d) => !d.hidden).querySelector(".aegis-modal__close").click()')
        time.sleep(1)
        check(dialog_state() is None, f'modal {index + 1} closes')

    visit('/toggle/', 'toggle')
    for selector, dark in (('.entry-content .hide-dark-mode > *', True), ('.entry-content .hide-light-mode > *', False)):
        state = f'return document.body.classList.contains("is-style-dark") === {str(dark).lower()}'
        tap(selector, state, f'dark mode {"on" if dark else "off"}')
        check(js(state), f'dark mode {"on" if dark else "off"}')
        shot('toggle-dark' if dark else 'toggle-light')

    if TARGET == 'mac':
        call('POST', base + '/window/rect', {'width': 500, 'height': 850})
    call('POST', base + '/url', {'url': SITE + '/'})
    time.sleep(2)
    is_open = 'return !!document.querySelector(".wp-block-navigation__responsive-container.is-menu-open")'
    tap('.wp-block-navigation__responsive-container-open', is_open, 'menu open')
    menu = js('''
        const menu = document.querySelector('.wp-block-navigation__responsive-container.is-menu-open');
        if (!menu) return null;
        const box = menu.getBoundingClientRect();
        return { width: Math.round(box.width), screen: innerWidth, links: menu.querySelectorAll('a').length };
    ''')
    check(bool(menu) and menu['links'] > 0, f'menu overlay opens {menu}')
    shot('menu-open')
    is_closed = 'return !document.querySelector(".wp-block-navigation__responsive-container.is-menu-open")'
    if menu:
        tap('.wp-block-navigation__responsive-container-close', is_closed, 'menu close')
    check(js(is_closed), 'menu overlay closes')
finally:
    call('DELETE', base)
    if os.environ.get('GITHUB_STEP_SUMMARY'):
        with open(os.environ['GITHUB_STEP_SUMMARY'], 'a', encoding='utf-8') as summary:
            summary.write(f'### Safari: {TARGET}\n\n```\n' + '\n'.join(results) + '\n```\n')

print(f'{TARGET}: {len(failures)} failure(s)')
sys.exit(1 if failures else 0)
