// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Reads the lines of a document aloud with the voices of the browser.
 *
 * @module     local_docmender/listen
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Pending from 'core/pending';

/** Letters of one piece. Some voices stop in the middle of a longer one. */
const PIECE = 180;

/**
 * Cuts a text at the end of sentences or words.
 *
 * @param {String} text The text.
 * @returns {String[]}
 */
const pieces = (text) => {
    const list = [];
    let rest = text.trim();
    while (rest.length > PIECE) {
        const part = rest.slice(0, PIECE);
        const sentence = Math.max(...['. ', '! ', '? ', '; ', '。', '؟ '].map((end) => part.lastIndexOf(end)));
        const at = sentence > 40 ? sentence + 1 : Math.max(part.lastIndexOf(' '), 0) || PIECE;
        list.push(rest.slice(0, at));
        rest = rest.slice(at).trim();
    }
    return rest ? [...list, rest] : list;
};

/**
 * The best voice for a language: the same country first, then any country.
 *
 * @param {String} tag Language tag.
 * @returns {SpeechSynthesisVoice|null}
 */
const voiceFor = (tag) => {
    const wanted = tag.toLowerCase();
    const voices = window.speechSynthesis.getVoices().map((voice) => ({voice, tag: voice.lang.toLowerCase().replace('_', '-')}));
    const found = voices.find((one) => one.tag === wanted)
        ?? voices.find((one) => one.tag.split('-')[0] === wanted.split('-')[0]);
    return found?.voice ?? null;
};

/**
 * Prepares the page.
 *
 * @param {String} id Id of the element around everything.
 */
export const init = (id) => {
    const root = document.getElementById(id);
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    if (!('speechSynthesis' in window) || !('SpeechSynthesisUtterance' in window)) {
        region('nospeech').hidden = false;
        return;
    }
    const speech = window.speechSynthesis;
    const play = root.querySelector('[data-action="play"]');
    const stop = root.querySelector('[data-action="stop"]');
    const lines = [...root.querySelectorAll('[data-region="line"]')];
    // Each start gets a number, so that late events of an older one change nothing.
    let run = 0;

    const show = (current) => {
        lines.forEach((line) => line.classList.toggle('dcm-line-now', line === current));
        current?.scrollIntoView({block: 'nearest'});
    };

    const finish = () => {
        run++;
        speech.cancel();
        show(null);
        stop.disabled = true;
    };

    const warn = async(tag) => {
        const note = region('novoice');
        const missing = tag !== '' && speech.getVoices().length > 0 && !voiceFor(tag);
        if (missing) {
            const pending = new Pending('local_docmender/listen:warn');
            const name = region('voice').selectedOptions[0].textContent;
            note.textContent = await getString('listennovoice', 'local_docmender', name);
            pending.resolve();
        }
        note.hidden = !missing;
    };

    const say = (text, tag) => new Promise((resolve) => {
        const utterance = new SpeechSynthesisUtterance(text);
        const voice = voiceFor(tag);
        utterance.lang = tag;
        utterance.rate = parseFloat(region('speed').value);
        if (voice) {
            utterance.voice = voice;
        }
        // Some browsers have voices but no sound: their sentences end without a beginning.
        let isstarted = false;
        utterance.onstart = () => {
            isstarted = true;
        };
        utterance.onend = () => resolve(isstarted);
        // A stop by the person arrives as an error as well, and is none.
        utterance.onerror = (event) => resolve(['canceled', 'interrupted'].includes(event.error));
        speech.speak(utterance);
    });

    const start = async(from) => {
        finish();
        const own = run;
        const noted = region('voice').value;
        warn(noted);
        stop.disabled = false;
        for (const line of lines.slice(from)) {
            show(line);
            const announcement = line.querySelector('[data-region="say"]')?.textContent ?? '';
            const words = line.querySelector('[data-region="words"]')?.textContent ?? '';
            const parts = [
                ...pieces(announcement).map((text) => [text, root.dataset.own]),
                ...pieces(words).map((text) => [text, noted || root.dataset.own]),
            ];
            for (const [text, tag] of parts) {
                const isheard = await say(text, tag);
                if (own !== run) {
                    return;
                }
                if (!isheard) {
                    region('nospeech').hidden = false;
                    finish();
                    return;
                }
            }
        }
        finish();
    };

    play.addEventListener('click', () => start(0));
    stop.addEventListener('click', () => {
        finish();
        play.focus();
    });
    region('voice').addEventListener('change', finish);
    region('speed').addEventListener('change', finish);
    // The voice would go on after the page is left.
    window.addEventListener('pagehide', finish);
    // Some browsers load their voices only when somebody asks for them.
    speech.getVoices();
    region('player').hidden = false;
};
