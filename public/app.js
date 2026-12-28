'use strict';

// Everything still works without this file. It adds three conveniences:
//
// 1. Tapping a picture opens it in a pop-up instead of leaving the page.
// 2. Chosen pictures are listed, with a note for each, and you can keep adding more.
// 3. Uploads go one file at a time, so that one bad file, or a lost connection,
//    doesn't spoil the rest.

// Makes an element: make('p', {className: 'quiet'}, 'Some text', anotherElement)
function make(tag, properties, ...children) {
    const element = Object.assign(document.createElement(tag), properties);
    element.append(...children);
    return element;
}

// --- 1. The picture viewer ---

const picture = make('img', {});
const fullSize = make('a', {target: '_blank'}, 'Open full size');
const closeButton = make('button', {type: 'button'}, 'Close');
const viewer = make('dialog', {className: 'viewer'}, picture, make('div', {className: 'bar'}, fullSize, closeButton));
viewer.setAttribute('aria-label', 'Picture');
document.body.append(viewer);

document.addEventListener('click', (event) => {
    const link = event.target.closest('a.zoom');
    // Leave "open in a new tab" clicks to the browser.
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey) {
        return;
    }
    event.preventDefault();
    picture.src = link.href;
    picture.alt = link.querySelector('img').alt;
    fullSize.href = link.dataset.full;
    viewer.showModal();
    // Gives the phone's Back button something to undo, so that it closes the
    // picture rather than leaving the page.
    history.pushState({viewer: true}, '');
});

closeButton.addEventListener('click', () => viewer.close());
viewer.addEventListener('click', (event) => {
    // The dialog itself is only hit by taps outside its contents.
    if (event.target === viewer) {
        viewer.close();
    }
});
viewer.addEventListener('close', () => {
    picture.removeAttribute('src');
    if (history.state?.viewer) {
        history.back();
    }
});
window.addEventListener('popstate', () => {
    if (viewer.open) {
        viewer.close();
    }
});

// --- 2. Choosing pictures ---
//
// Normally, choosing again replaces whatever was chosen before, and there's
// nowhere to write about each picture. So the browser's own file field is hidden,
// its label becomes an "add" button, and the pictures are listed above it.
//
// On the field: data-more is the button's text once something has been chosen,
// and data-note, if it's there, gives each picture a text box with that label.

/** For each file field, its chosen pictures: a Map of {file, note}, where note is a text box or null. */
const selections = new Map();

for (const input of document.querySelectorAll('input[type=file][multiple]')) {
    const chosen = new Map();
    selections.set(input, chosen);

    const label = input.closest('label');
    const text = label.querySelector('span');
    const emptyText = text.textContent;
    const wantsNotes = 'note' in input.dataset;
    const list = make('div', {className: wantsNotes ? 'chosen' : 'tiles', hidden: true});
    label.classList.add('add-files');
    label.before(list);

    // Puts the whole collection back into the field, so that the browser sees
    // one ordinary selection.
    const update = () => {
        const files = new DataTransfer();
        chosen.forEach(({file}) => files.items.add(file));
        input.files = files.files;
        list.hidden = !chosen.size;
        text.textContent = chosen.size ? input.dataset.more : emptyText;
    };

    const add = () => {
        for (const file of input.files) {
            const key = [file.name, file.size, file.lastModified].join('|');
            if (chosen.has(key)) {
                continue;
            }

            // The page's security policy has to allow blob: images. See Page.php.
            const image = make('img', {src: URL.createObjectURL(file), alt: file.name, decoding: 'async'});
            const remove = make('button', {type: 'button', className: 'remove'}, wantsNotes ? 'Remove' : '\u00d7');
            remove.setAttribute('aria-label', `Remove ${file.name}`);
            const note = wantsNotes ? make('textarea', {rows: 2}) : null;
            const row = note
                ? make('div', {className: 'edit-image'}, image, make('div', {}, make('label', {}, input.dataset.note, note), remove))
                : make('div', {className: 'preview'}, image, remove);

            chosen.set(key, {file, note});
            remove.addEventListener('click', () => {
                URL.revokeObjectURL(image.src);
                chosen.delete(key);
                row.remove();
                update();
                input.focus();
            });
            list.append(row);
        }
        update();
    };

    input.addEventListener('change', add);
    add(); // Browsers can restore a selection when you go back to a page.
}

// --- 3. Uploads ---
//
// Works on any form with data-upload. Each picture goes to upload.php by itself,
// and then the page moves on to data-next. A form with data-save is sent first,
// without its pictures, and the server says which drawing they belong to and
// where to go next.

/** Sends a form and returns the server's JSON, or throws an Error that's fit to show. */
async function post(url, data) {
    let response;
    try {
        response = await fetch(url, {method: 'POST', body: data});
    } catch (error) {
        // The browser doesn't tell scripts why, but its console and Network tab
        // do. The server never saw the request, so its log has nothing.
        console.error(`Couldn't send to ${url}:`, error);
        throw new Error("The browser couldn't send this. Either the connection dropped, the file was moved, or an ad blocker stopped it.");
    }
    let answer;
    try {
        answer = await response.json();
    } catch {
        throw new Error(`The server gave an answer that made no sense (HTTP ${response.status}). You may need to log in again.`);
    }
    if (answer.error) {
        throw new Error(answer.error);
    }
    return answer;
}

for (const form of document.querySelectorAll('form[data-upload]')) {
    const inputs = [...form.querySelectorAll('input[type=file]')];
    const status = make('p', {className: 'notice', hidden: true});
    status.setAttribute('role', 'status');
    form.after(status);

    form.addEventListener('submit', async (event) => {
        const queue = inputs.flatMap((input) => 
            [...selections.get(input).values()].map(({file, note}) => ({file, kind: input.dataset.kind, note: note?.value ?? ''})));
        if (!queue.length) {
            return; // Nothing to upload, so the browser can send the form as usual.
        }
        event.preventDefault();

        const button = form.querySelector('button.primary');
        button.disabled = true;
        status.hidden = false;
        status.textContent = 'Saving…';

        let saved = {next: form.dataset.next};
        if ('save' in form.dataset) {
            const fields = new FormData(form);
            inputs.forEach((input) => fields.delete(input.name));
            fields.set('ajax', '1');
            try {
                saved = await post(form.action, fields);
            } catch (error) {
                status.textContent = error.message;
                button.disabled = false;
                return;
            }
        }
        form.hidden = true;
        sendAll(queue, saved, {added: 0, skipped: 0});
    });

    async function sendAll(queue, saved, totals) {
        const failed = [];
        const warn = (event) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        // Asks the phone not to go to sleep halfway through. Not every browser can.
        const awake = await navigator.wakeLock?.request('screen').catch(() => null);

        for (const [index, item] of queue.entries()) {
            status.textContent = `Uploading ${index + 1} of ${queue.length}…`;
            try {
                if (item.file.size > Number(form.dataset.limit)) {
                    throw new Error('Larger than the server allows.');
                }
                const data = new FormData();
                data.set('form_token', form.elements.form_token.value);
                data.set('kind', item.kind);
                if (saved.drawing) {
                    data.set('drawing', saved.drawing);
                }
                data.set('note', item.note);
                data.set('file', item.file);
                (await post('upload.php', data)).added ? totals.added++ : totals.skipped++;
            } catch (error) {
                failed.push({...item, message: error.message});
            }
        }

        awake?.release();
        window.removeEventListener('beforeunload', warn);
        const next = saved.next + `&added=${totals.added}&skipped=${totals.skipped}`;
        if (!failed.length) {
            location.href = next;
            return;
        }

        const retry = make('button', {type: 'button', className: 'primary'}, 'Try these again');
        const carryOn = make('a', {className: 'button', href: next}, 'Carry on without them');
        status.replaceChildren(
            `${queue.length - failed.length} of ${queue.length} uploaded. These didn't:`,
            make('ul', {}, ...failed.map(({file, message}) => make('li', {}, `${file.name}: ${message}`))),
            make('div', {className: 'actions'}, retry, carryOn),
        );
        retry.addEventListener('click', () => sendAll(failed, saved, totals));
    }
}
