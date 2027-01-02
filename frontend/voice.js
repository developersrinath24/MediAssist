import { VoiceConversation } from '@elevenlabs/client';
import 'bootstrap/dist/css/bootstrap.min.css';

const el = id => document.getElementById(id);
const csrf = document.querySelector('#chat input[type=hidden]');
let queue = Promise.resolve();
function post(path, values = {}) {
    const task = queue.then(async () => {
        const response = await fetch(document.querySelector('main').dataset.url + '/' + path, {
            method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({...values, [csrf.name]: csrf.value})
        });
        const data = await response.json();
        if (!data.csrf) throw new Error();
        csrf.value = data.csrf;
        return data;
    });
    queue = task.catch(() => {});
    return task;
}

function line(container, text, mine = false) {
    const p = document.createElement('p');
    p.textContent = text;
    if (mine) p.className = 'mine';
    container.append(p);
    container.scrollTop = container.scrollHeight;
    return p;
}

async function send(path, values) {
    const box = el('messages');
    const pending = line(box, 'Checking…');
    try {
        const data = await post(path, values);
        pending.textContent = data.error || data.reply;
        if (data.action) {
            const review = line(box, data.action.label + '\n');
            for (const choice of ['Approve', 'Reject']) {
                const button = document.createElement('button');
                button.className = 'btn btn-sm me-2 mt-2 ' + (choice === 'Approve' ? 'btn-success' : 'btn-outline-danger');
                button.textContent = choice;
                button.onclick = () => {
                    review.remove();
                    send('decision', {token: data.action.token, choice: choice.toLowerCase()});
                };
                review.append(button);
            }
        }
    } catch {
        pending.textContent = 'Connection lost. Refresh and check My appointments before retrying.';
    }
    box.scrollTop = box.scrollHeight;
}

el('chat').onsubmit = async event => {
    event.preventDefault();
    const message = el('message').value.trim();
    if (!message) return;
    line(el('messages'), message, true);
    el('message').value = '';
    await send('chat', {message});
};
el('suggestions').onclick = event => {
    if (event.target.tagName === 'BUTTON') {
        el('message').value = event.target.textContent;
        el('chat').requestSubmit();
    }
};

let active;
const talk = el('talk'), mute = el('mute'), share = el('share');
const state = text => { el('state').textContent = text; };
async function stop(call, status, message) {
    if (active !== call) return;
    active = null;
    el('voice-text').hidden = true;
    el('utterance').value = '';
    clearTimeout(call.timer);
    state(message);
    talk.disabled = mute.disabled = true;
    try {
        await call.session?.endSession();
        if (call.reference) {
            const result = await post('voice/finish', {
                reference: call.reference, status, conversation: call.id || '',
                transcript: call.share ? call.lines.join('\n').slice(0, 10000) : ''
            });
            if (!result.saved) throw new Error();
        }
    } catch {
        state(message + ' Session details could not be saved.');
    } finally {
        talk.textContent = 'Start voice';
        mute.textContent = 'Mute';
        talk.disabled = share.disabled = false;
    }
}

function transcript(call, source, text) {
    if (active !== call) return;
    const entry = (source === 'user' ? 'You: ' : 'Assistant: ') + text;
    call.lines.push(entry);
    line(el('transcript'), entry);
}
el('voice-text').onsubmit = event => {
    event.preventDefault();
    const text = el('utterance').value.trim();
    if (!text || !active?.session) return;
    active.session.sendUserMessage(text);
    transcript(active, 'user', text);
    el('utterance').value = '';
};
mute.onclick = () => {
    active.muted = !active.muted;
    active.session.setMicMuted(active.muted);
    mute.textContent = active.muted ? 'Unmute' : 'Mute';
};
talk.onclick = async () => {
    if (active) return stop(active, 'ended', 'Conversation ended.');
    const call = active = {lines: [], share: share.checked};
    talk.disabled = share.disabled = true;
    el('transcript').replaceChildren();
    state('Waiting for microphone permission…');
    call.timer = setTimeout(() => stop(call, 'timeout', 'Connection timed out.'), 30000);
    try {
        const stream = await navigator.mediaDevices.getUserMedia({audio: true});
        stream.getTracks().forEach(track => track.stop());
        if (active !== call) return;
        state('Connecting…');
        const data = await post('voice/start');
        call.reference = data.reference;
        if (active !== call) {
            if (call.reference) await post('voice/finish', {reference: call.reference, status: 'timeout'});
            return;
        }
        if (!data.signedUrl) return stop(call, 'failed', data.error || 'Voice service unavailable.');
        const suggest = id => {
            if (active !== call) return 'Session ended';
            const link = el(id).cloneNode(true);
            link.removeAttribute('id');
            link.target = '_blank';
            link.rel = 'noopener';
            link.className = 'btn btn-light';
            line(el('transcript'), '').append(link);
            return 'Link displayed';
        };
        call.session = await VoiceConversation.startSession({
            signedUrl: data.signedUrl, connectionType: 'websocket', dynamicVariables: data.dynamicVariables,
            clientTools: {open_booking_page: () => suggest('booking'), show_my_consultations: () => suggest('appointments')},
            onMessage: ({source, message}) => transcript(call, source, message),
            onModeChange: ({mode}) => {
                call.mode = mode;
                if (active === call) state(mode === 'speaking' ? 'Speaking' : 'Listening');
            },
            onDisconnect: () => stop(call, 'disconnected', 'Voice disconnected. Start again to reconnect.'),
            onError: () => stop(call, 'failed', 'Voice connection failed.')
        });
        if (active !== call) return call.session.endSession();
        call.id = call.session.getId();
        clearTimeout(call.timer);
        call.timer = setTimeout(() => stop(call, 'timeout', 'Five-minute session ended.'), 300000);
        talk.textContent = 'Stop voice';
        talk.disabled = mute.disabled = false;
        el('voice-text').hidden = false;
        state(call.mode === 'speaking' ? 'Speaking' : 'Listening');
    } catch (error) {
        await stop(call, 'failed', error.name === 'NotAllowedError' ? 'Microphone access denied.' : 'Check your microphone and network.');
    }
};
