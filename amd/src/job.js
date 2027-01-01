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
 * Keeps a mass job going while its page is open, and shows how far it is.
 *
 * When the page is closed or the server cannot be reached, a task of Moodle does the rest.
 *
 * @module     local_docmender/job
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'core/ajax';
import Pending from 'core/pending';

/** @var {Number} Longest time for one answer. The server works for eight seconds, a large file can take longer. */
const TIMEOUT = 90000;

/** @var {Number} Failures in a row before the page gives up. */
const TRIES = 4;

/** @var {Number} Steps between two messages for screen readers, in percent. */
const SPOKEN = 25;

const wait = (time) => new Promise((resolve) => setTimeout(resolve, time));

/**
 * Starts the work.
 *
 * @param {Number} courseid The course.
 * @param {Number} jobid The job.
 */
export const init = async(courseid, jobid) => {
    const page = document.querySelector('.dcm-progress');
    if (!page) {
        return;
    }
    const pending = new Pending('local_docmender/job');
    const bar = page.querySelector('progress');
    const spoken = page.querySelector('[role=status]');
    let failures = 0;
    let last = 0;
    while (failures < TRIES) {
        try {
            // One request after the other: each one continues where the last one has stopped.
            const state = await call([{
                methodname: 'local_docmender_continue_job',
                args: {courseid, jobid},
            }], true, true, false, TIMEOUT)[0];
            failures = 0;
            bar.max = state.all;
            bar.value = state.done;
            page.querySelector('.dcm-done').textContent = state.done;
            const percent = state.all ? 100 * state.done / state.all : 100;
            if (percent >= last + SPOKEN) {
                last = percent;
                spoken.textContent = `${state.done} / ${state.all}`;
            }
            if (!state.busy) {
                window.location.replace(page.dataset.url);
                pending.resolve();
                return;
            }
            // Short pause, also for the case that the task is working on the same job.
            await wait(500);
        } catch (error) {
            failures++;
            await wait(2000 * failures);
        }
    }
    page.querySelector('.dcm-stopped').hidden = false;
    pending.resolve();
};
