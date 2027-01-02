import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

// Run the actual UI event handlers with deterministic microphone and SDK doubles.
const source = readFileSync(new URL('./voice.js', import.meta.url), 'utf8').replace(/^import .*;$/gm, '');
function setup(denied = false) {
    const nodes = new Map();
    function element(id) {
        return {
            id, children: [], dataset: {url: '/patient/assistant'},
            append(node) { this.children.push(node); },
            replaceChildren() { this.children = []; },
            cloneNode() { return element(id); },
            removeAttribute() {}
        };
    }
    function el(id) {
        if (!nodes.has(id)) nodes.set(id, element(id));
        return nodes.get(id);
    }
    const session = {
        getId: () => 'conv_fixture',
        setMicMuted(value) { this.muted = value; },
        sendUserMessage(value) { this.sent = value; },
        endSession() { this.closed = true; }
    };
    const requests = [];
    const sdk = {startSession(options) { this.options = options; return session; }};
    const timers = new Map();
    vm.runInNewContext(source, {
        URLSearchParams, VoiceConversation: sdk,
        document: {getElementById: el, createElement: element, querySelector: el},
        navigator: {mediaDevices: {getUserMedia() {
            if (denied) throw {name: 'NotAllowedError'};
            return {getTracks: () => []};
        }}},
        setTimeout(fn, ms) { timers.set(ms, fn); return ms; },
        clearTimeout(ms) { timers.delete(ms); },
        fetch(url, options) {
            requests.push({url, data: Object.fromEntries(options.body)});
            return {json: () => ({csrf: 'token', reference: 'ref', signedUrl: 'wss://example.test', saved: true})};
        }
    });
    return {el, sdk, timers, session, requests};
}

test('tools display the correct links while transcripts contain only conversation turns', async () => {
    const {el, sdk, requests, session} = setup();
    el('share').checked = true;
    await el('talk').onclick();
    const options = sdk.options;
    options.onModeChange({mode: 'speaking'});
    assert.equal(el('state').textContent, 'Speaking');
    options.onModeChange({mode: 'listening'});
    assert.equal(el('state').textContent, 'Listening');
    el('mute').onclick();
    assert.equal(session.muted, true);
    el('mute').onclick();
    assert.equal(session.muted, false);
    el('utterance').value = 'Show appointments';
    el('voice-text').onsubmit({preventDefault() {}});
    assert.equal(session.sent, 'Show appointments');
    options.onMessage({source: 'ai', message: 'Here is the link.'});
    options.clientTools.open_booking_page();
    options.clientTools.show_my_consultations();
    const links = el('transcript').children.slice(-2).map(p => p.children[0]);
    assert.deepEqual(links.map(a => a.id), ['booking', 'appointments']);
    await el('talk').onclick();
    assert.equal(session.closed, true);
    assert.equal(requests[1].data.transcript, 'You: Show appointments\nAssistant: Here is the link.');
    assert.equal(requests[1].data.conversation, 'conv_fixture');
    assert.equal(requests[1].data.status, 'ended');
});

test('microphone denial never requests a URL', async () => {
    const {el, requests} = setup(true);
    await el('talk').onclick();
    assert.equal(el('state').textContent, 'Microphone access denied.');
    assert.equal(requests.length, 0);
});

for (const status of ['timeout', 'disconnected', 'failed']) {
    test(status + ' ends once without transcript consent', async () => {
        const {el, sdk, timers, requests} = setup();
        await el('talk').onclick();
        sdk.options.onMessage({source: 'user', message: 'Private'});
        if (status === 'timeout') await timers.get(300000)();
        if (status === 'disconnected') await sdk.options.onDisconnect();
        if (status === 'failed') await sdk.options.onError();
        await sdk.options.onDisconnect();
        assert.equal(requests.length, 2);
        assert.equal(requests[1].data.status, status);
        assert.equal(requests[1].data.transcript, '');
        assert.equal(el('talk').disabled, false);
    });
}
