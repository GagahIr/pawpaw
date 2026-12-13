import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const source = await readFile(new URL('../../resources/js/pawpaw-animations.js', import.meta.url), 'utf8');

async function loadPage({ animationType = 'fade-up', reduced = false, observerAvailable = true, observerThrows = false, animationThrows = false, animationAvailable = true } = {}) {
    const listeners = new Map();
    const timers = new Map();
    const observers = [];
    const animations = [];
    const media = { matches: reduced, addEventListener: (_, callback) => listeners.set('motion-change', callback) };
    const style = { opacity: '1', transform: 'none', removeProperty(key) { delete this[key]; } };
    const element = { style, dataset: { animate: animationType, animateDelay: '0.1' }, hasAttribute(name) { return name === 'data-animate'; } };
    if (animationAvailable) {
        element.animate = (keyframes, options) => {
            if (animationThrows) throw new Error('Animation unavailable');
            let resolve;
            let reject;
            const finished = new Promise((ok, fail) => { resolve = ok; reject = fail; });
            const animation = { keyframes, options, finished, cancelled: false, cancel() { this.cancelled = true; }, finish: resolve, fail: reject };
            animations.push(animation);
            return animation;
        };
    }
    class Observer {
        constructor(callback) {
            if (observerThrows) throw new Error('Observer unavailable');
            this.callback = callback;
            this.elements = new Set();
            observers.push(this);
        }
        observe(value) { this.elements.add(value); }
        unobserve(value) { this.elements.delete(value); }
        disconnect() { this.elements.clear(); }
        enter() { this.callback([...this.elements].map(target => ({ target, isIntersecting: true })), this); }
    }
    const sandbox = {
        document: { readyState: 'complete', querySelectorAll: () => [element], addEventListener: (name, fn) => listeners.set(name, fn) },
        matchMedia: () => media,
        setTimeout: callback => { const id = Symbol(); timers.set(id, callback); return id; },
        clearTimeout: id => timers.delete(id),
        console,
    };
    if (observerAvailable) sandbox.IntersectionObserver = Observer;
    sandbox.window = sandbox;
    const context = vm.createContext(sandbox);
    vm.runInContext(source, context);
    return { element, animations, observers, timers, media, listeners, async flush() { await new Promise(resolve => setImmediate(resolve)); } };
}

function assertReadable(page) {
    assert.equal(page.element.style.opacity, '1');
    assert.equal(page.element.style.transform, 'none');
}

test('content stays readable before entering the viewport', async () => {
    const page = await loadPage();
    assertReadable(page);
    assert.equal(page.animations.length, 0);
});

test('entering the viewport starts one animation without hiding the underlying content', async () => {
    const page = await loadPage();
    page.observers[0].enter();
    assert.equal(page.animations.length, 1);
    assertReadable(page);
    page.listeners.get('livewire:navigated')();
    assert.equal(page.animations.length, 1);
    page.animations[0].finish();
    await page.flush();
    assert.equal(page.animations[0].cancelled, true);
    assert.equal(page.timers.size, 0);
    assertReadable(page);
});

test('a synchronous animation failure leaves content readable', async () => {
    const page = await loadPage({ animationThrows: true });
    assert.doesNotThrow(() => page.observers[0].enter());
    assertReadable(page);
});

test('an animation rejection releases its effect and leaves content readable', async () => {
    const page = await loadPage();
    page.observers[0].enter();
    page.animations[0].fail(new Error('Animation interrupted'));
    await page.flush();
    assert.equal(page.animations[0].cancelled, true);
    assertReadable(page);
});

test('a stalled animation is cancelled by the recovery timeout', async () => {
    const page = await loadPage();
    page.observers[0].enter();
    for (const callback of [...page.timers.values()]) callback();
    assert.equal(page.animations[0].cancelled, true);
    assertReadable(page);
});

for (const options of [{ observerAvailable: false }, { observerThrows: true }, { animationAvailable: false }, { reduced: true }]) {
    test(`unsupported or reduced animation leaves content readable: ${JSON.stringify(options)}`, async () => {
        const page = await loadPage(options);
        assertReadable(page);
        assert.equal(page.animations.length, 0);
    });
}

test('changing to reduced motion cancels active effects', async () => {
    const page = await loadPage();
    page.observers[0].enter();
    page.media.matches = true;
    page.listeners.get('motion-change')();
    assert.equal(page.animations[0].cancelled, true);
    assert.equal(page.timers.size, 0);
    assertReadable(page);
});

test('navigation disconnects observers and cancels active effects', async () => {
    const page = await loadPage();
    page.observers[0].enter();
    page.listeners.get('livewire:navigating')();
    assert.equal(page.animations[0].cancelled, true);
    assert.equal(page.timers.size, 0);
    assertReadable(page);
});

test('an observer callback queued before navigation cannot restart a stale animation', async () => {
    const page = await loadPage();
    const observer = page.observers[0];
    page.listeners.get('livewire:navigating')();
    assert.doesNotThrow(() => observer.callback([{ target: page.element, isIntersecting: true }], observer));
    assert.equal(page.animations.length, 0);
    assertReadable(page);
});

test('soft-pop fades and scales without sliding sideways', async () => {
    const page = await loadPage({ animationType: 'soft-pop' });
    page.observers[0].enter();
    assert.equal(page.animations[0].keyframes[0].transform, 'scale(.98)');
    assert.equal(page.animations[0].keyframes[1].transform, 'none');
    assertReadable(page);
});
