// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * The list of frequently used comments in the form editor: adding, moving and deleting them without reloading the page.
 *
 * @module     gradingform_matrix/local/comments
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {IDS} from 'gradingform_matrix/local/selectors';

const SELECTORS = {
    LIST: '.comments-list',
    COMMENT: '.comment',
    TEMPLATE: '[data-region="gradingform_matrix-newcomment"]',
};

/**
 * Adds an empty comment at the end of the list.
 *
 * @param {HTMLElement} root
 */
const add = (root) => {
    const list = root.querySelector(SELECTORS.LIST);
    const numbers = [...list.querySelectorAll(SELECTORS.COMMENT)].map((comment) =>
        parseInt(comment.id.match(/-NEWID(\d+)$/)?.[1] ?? 0, 10));
    const id = `NEWID${Math.max(0, ...numbers) + 1}`;
    const html = root.querySelector(SELECTORS.TEMPLATE).innerHTML;
    list.insertAdjacentHTML('beforeend', html.replaceAll('{COMMENT-id}', id));
    list.lastElementChild.querySelector('textarea').focus();
};

/**
 * Deletes a comment, asking first if it has text.
 *
 * @param {HTMLElement} root
 * @param {HTMLElement} comment
 */
const remove = async(root, comment) => {
    if (comment.querySelector('textarea').value.trim() !== '') {
        const pending = new Pending('gradingform_matrix/local/comments:delete');
        // Only opening the dialogue is pending work, not the wait for an answer.
        const answer = Notification.deleteCancelPromise(
            getString('confirmation', 'admin'),
            getString('confirmdeletecomment', 'gradingform_matrix')
        );
        pending.resolve();
        try {
            await answer;
        } catch {
            return;
        }
    }
    comment.remove();
    root.querySelector(`#${CSS.escape(root.id)}-addcomment`).focus();
};

/**
 * Makes the buttons of the list work.
 *
 * @param {String} name the form element name
 */
export const init = (name) => {
    const root = document.getElementById(IDS.comments(name));
    if (!root) {
        return;
    }
    root.addEventListener('click', (event) => {
        const button = event.target.closest('input[type=submit]');
        if (!button) {
            return;
        }
        // Without JavaScript these buttons submit the form, and the server does the work.
        event.preventDefault();
        const comment = button.closest(SELECTORS.COMMENT);
        switch (button.id.split('-').pop()) {
            case 'addcomment':
                add(root);
                break;
            case 'delete':
                remove(root, comment);
                break;
            case 'moveup':
                comment.previousElementSibling?.before(comment);
                button.focus();
                break;
            case 'movedown':
                comment.nextElementSibling?.after(comment);
                button.focus();
                break;
        }
    });
};
