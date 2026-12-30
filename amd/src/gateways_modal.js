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
 * M-Pesa payment modal: phone entry, STK push, live status polling, success/failure.
 *
 * @module     paygw_mpesa/gateways_modal
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Templates from 'core/templates';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import * as Str from 'core/str';

const POLL_INTERVAL = 3000;
const CLIENT_TIMEOUT = 180000;
const PHONE_PATTERN = /^(?:\+?254|0)?([17]\d{8})$/;

/**
 * Client-side mirror of \paygw_mpesa\local\phone_number::normalise().
 *
 * @param {string} input
 * @returns {string|null}
 */
export const normalisePhone = (input) => {
    const trimmed = (input || '').trim();
    if (!/^\+?[0-9\s\-.()]+$/.test(trimmed)) {
        return null;
    }
    const digits = trimmed.replace(/[^\d+]/g, '').replace(/^\+/, '');
    const match = digits.match(PHONE_PATTERN);
    return match ? '254' + match[1] : null;
};

const call = (methodname, args) => Ajax.call([{methodname, args}])[0];

/**
 * Process the payment.
 *
 * @param {string} component Name of the component that the itemId belongs to
 * @param {string} paymentArea The area of the component that the itemId belongs to
 * @param {number} itemId An internal identifier that is used by the component
 * @param {string} description Description of the payment
 * @returns {Promise<string>}
 */
export const process = async(component, paymentArea, itemId, description) => {
    const config = await call('paygw_mpesa_get_config_for_js', {component, paymentarea: paymentArea, itemid: itemId});
    const body = await Templates.render('paygw_mpesa/mpesa_modal_body', {
        cost: config.cost,
        description,
        simulator: config.simulator,
        uniqid: Date.now().toString(36),
    });
    const modal = await Modal.create({
        title: await Str.getString('paywithmpesa', 'paygw_mpesa'),
        body,
        show: true,
        removeOnClose: true,
    });

    return new Promise((resolve) => {
        const root = modal.getRoot()[0].querySelector('[data-region="paygw-mpesa"]');
        const q = (sel) => root.querySelector(sel);
        const phoneInput = q('[data-region="phone"]');
        const hint = q('[data-region="phone-hint"]');
        let timer = null;
        let closed = false;
        let startedAt = 0;

        const show = (step) => {
            root.querySelectorAll('[data-step]').forEach((el) => el.classList.toggle('d-none', el.dataset.step !== step));
            root.dataset.state = step;
        };
        const stopPolling = () => {
            if (timer) {
                clearTimeout(timer);
                timer = null;
            }
        };
        const setSending = (sending) => {
            q('[data-action="send"]').disabled = sending;
            q('[data-region="send-spinner"]').classList.toggle('d-none', !sending);
        };
        const fail = (message) => {
            stopPolling();
            q('[data-region="failure-text"]').textContent = message;
            show('failure');
        };
        const succeed = async(status) => {
            stopPolling();
            q('[data-region="success-text"]').textContent = status.message;
            show('success');
            // Keep outside clicks from dismissing the modal while we hand back to core.
            modal.getRoot().on(ModalEvents.outsideClick, (e) => e.preventDefault());
            setTimeout(() => {
                modal.hide();
                resolve(status.message);
            }, 2200);
        };
        const handleStatus = (status) => {
            if (closed) {
                return;
            }
            if (status.status === 'completed') {
                succeed(status);
            } else if (status.final) {
                fail(status.message);
            } else if (Date.now() - startedAt > CLIENT_TIMEOUT) {
                Str.getString('status:expired', 'paygw_mpesa').then(fail).catch(Notification.exception);
            } else {
                q('[data-region="waiting-status"]').textContent = status.message;
                timer = setTimeout(() => poll(status.transactionid), POLL_INTERVAL);
            }
        };
        const poll = (transactionid) => {
            call('paygw_mpesa_get_payment_status', {transactionid})
                .then(handleStatus)
                .catch(() => {
                    // Network blip: keep polling, the payment is settled server-side regardless.
                    timer = setTimeout(() => poll(transactionid), POLL_INTERVAL * 2);
                });
        };

        phoneInput.addEventListener('input', () => {
            hint.classList.remove('is-error');
            hint.textContent = hint.dataset.hint;
            phoneInput.classList.remove('is-invalid');
        });

        q('[data-step="enter"]').addEventListener('submit', async(e) => {
            e.preventDefault();
            const msisdn = normalisePhone(phoneInput.value);
            if (!msisdn) {
                hint.textContent = await Str.getString('error:invalidphone', 'paygw_mpesa');
                hint.classList.add('is-error');
                phoneInput.classList.add('is-invalid');
                phoneInput.focus();
                return;
            }
            setSending(true);
            try {
                const status = await call('paygw_mpesa_initiate_payment',
                    {component, paymentarea: paymentArea, itemid: itemId, phone: phoneInput.value});
                setSending(false);
                if (status.final) {
                    fail(status.message);
                    return;
                }
                q('[data-region="waiting-text"]').textContent = await Str.getString('checkphone_desc', 'paygw_mpesa',
                    {amount: status.amount, phone: status.phone});
                startedAt = Date.now();
                show('waiting');
                timer = setTimeout(() => poll(status.transactionid), POLL_INTERVAL);
            } catch (error) {
                setSending(false);
                hint.textContent = error.message || error.error || String(error);
                hint.classList.add('is-error');
            }
        });

        const backToStart = () => {
            stopPolling();
            show('enter');
            phoneInput.focus();
        };
        q('[data-action="change"]').addEventListener('click', backToStart);
        q('[data-action="retry"]').addEventListener('click', backToStart);

        modal.getRoot().on(ModalEvents.hidden, () => {
            closed = true;
            stopPolling();
        });
        show('enter');
        setTimeout(() => phoneInput.focus(), 200);
    });
};
