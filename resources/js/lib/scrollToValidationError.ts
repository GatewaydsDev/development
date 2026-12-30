let pending = false;
let frame = 0;
let expireTimer = 0;
let animation = 0;
let focusTimer = 0;
let savedWindowScroll = 0;
let savedElementScrolls: Array<[HTMLElement, number]> = [];

function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function scrollTarget(error: HTMLElement) {
    const parent = error.parentElement;

    if (
        !parent ||
        parent.tagName === 'FORM' ||
        parent.tagName === 'BODY' ||
        parent.tagName === 'MAIN'
    ) {
        return error;
    }

    return parent;
}

function fieldFrom(node: Element | null): HTMLElement | null {
    if (!(node instanceof HTMLElement)) {
        return null;
    }

    if (node.matches('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [role="combobox"]')) {
        return node;
    }

    return node.querySelector<HTMLElement>(
        'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [role="combobox"]',
    );
}

function fieldFor(error: HTMLElement) {
    const named = error.getAttribute('data-validation-for');

    if (named) {
        const field = document.getElementById(named);

        if (field) {
            return field;
        }
    }

    let sibling = error.previousElementSibling;

    while (sibling) {
        const field = fieldFrom(sibling);

        if (field) {
            return field;
        }

        sibling = sibling.previousElementSibling;
    }

    return fieldFrom(scrollTarget(error));
}

function scrollParent(element: HTMLElement): HTMLElement | Window {
    let node: HTMLElement | null = element.parentElement;

    while (node && node !== document.body) {
        const style = window.getComputedStyle(node);
        const overflowY = style.overflowY;

        if ((overflowY === 'auto' || overflowY === 'scroll') && node.scrollHeight > node.clientHeight + 1) {
            return node;
        }

        node = node.parentElement;
    }

    return window;
}

function easeOutCubic(progress: number) {
    return 1 - (1 - progress) ** 3;
}

function snapshotScrollPositions() {
    savedWindowScroll = window.scrollY;
    savedElementScrolls = [];

    document.querySelectorAll<HTMLElement>('*').forEach((node) => {
        if (node.scrollTop > 0) {
            savedElementScrolls.push([node, node.scrollTop]);
        }
    });
}

function restoreScrollPositions() {
    window.scrollTo(0, savedWindowScroll);

    savedElementScrolls.forEach(([node, top]) => {
        if (node.isConnected) {
            node.scrollTop = top;
        }
    });
}

function animateScroll(container: HTMLElement | Window, destination: number, onDone?: () => void) {
    window.cancelAnimationFrame(animation);

    const start = container instanceof HTMLElement ? container.scrollTop : window.scrollY;
    const distance = destination - start;

    const finish = () => {
        if (container instanceof HTMLElement) {
            container.scrollTop = destination;
        } else {
            window.scrollTo(0, destination);
        }

        onDone?.();
    };

    if (Math.abs(distance) < 2 || prefersReducedMotion()) {
        finish();
        return;
    }

    const started = performance.now();
    const duration = Math.min(700, Math.max(320, Math.abs(distance) * 0.45));

    const tick = (now: number) => {
        const progress = Math.min(1, (now - started) / duration);
        const next = start + distance * easeOutCubic(progress);

        if (container instanceof HTMLElement) {
            container.scrollTop = next;
        } else {
            window.scrollTo(0, next);
        }

        if (progress < 1) {
            animation = window.requestAnimationFrame(tick);
            return;
        }

        onDone?.();
    };

    animation = window.requestAnimationFrame(tick);
}

function scrollElementIntoView(element: HTMLElement, onDone?: () => void) {
    const container = scrollParent(element);

    if (!(container instanceof HTMLElement)) {
        const rect = element.getBoundingClientRect();
        const destination = window.scrollY + rect.top - window.innerHeight / 2 + rect.height / 2;
        animateScroll(window, Math.max(0, destination), onDone);
        return;
    }

    const rect = element.getBoundingClientRect();
    const parentRect = container.getBoundingClientRect();
    const destination = container.scrollTop + rect.top - parentRect.top - container.clientHeight / 2 + rect.height / 2;
    animateScroll(container, Math.max(0, destination), onDone);
}

function clearInvalidMarks() {
    document.querySelectorAll<HTMLElement>('.validation-invalid').forEach((field) => {
        field.classList.remove('validation-invalid');
    });
}

function markInvalid(field: HTMLElement | null) {
    if (!field) {
        return;
    }

    field.classList.add('validation-invalid');
}

let watchingEdits = false;

function watchInvalidEdits() {
    if (watchingEdits) {
        return;
    }

    watchingEdits = true;

    const clearEditedField = (event: Event) => {
        const target = event.target;

        if (!(target instanceof HTMLElement)) {
            return;
        }

        target.classList.remove('validation-invalid');
        target.closest('.validation-invalid')?.classList.remove('validation-invalid');
    };

    document.addEventListener('input', clearEditedField, true);
    document.addEventListener('change', clearEditedField, true);
}

function scrollToValidationError() {
    frame = 0;

    if (!pending) {
        return;
    }

    const errors = [
        ...document.querySelectorAll<HTMLElement>('[data-validation-error]'),
    ].filter((error) => error.getClientRects().length > 0);

    if (errors.length === 0) {
        return;
    }

    errors.sort(
        (left, right) =>
            left.getBoundingClientRect().top - right.getBoundingClientRect().top,
    );

    clearInvalidMarks();

    errors.forEach((error) => {
        markInvalid(fieldFor(error));
    });

    const target = errors[0];
    const field = fieldFor(target) ?? scrollTarget(target);
    const focusField = () => {
        if (field && typeof field.focus === 'function') {
            field.focus({ preventScroll: true });
        }
    };

    restoreScrollPositions();
    scrollElementIntoView(field, focusField);
    window.clearTimeout(focusTimer);
    focusTimer = window.setTimeout(focusField, 760);

    pending = false;
}

function scheduleScroll() {
    if (frame !== 0) {
        return;
    }

    frame = window.requestAnimationFrame(() => {
        frame = window.requestAnimationFrame(scrollToValidationError);
    });
}

export function requestValidationScroll() {
    watchInvalidEdits();
    snapshotScrollPositions();
    pending = true;
    window.clearTimeout(expireTimer);
    expireTimer = window.setTimeout(() => {
        pending = false;
    }, 4000);
    window.setTimeout(scheduleScroll, 0);
    window.setTimeout(scheduleScroll, 60);
    window.setTimeout(scheduleScroll, 300);
}

export function schedulePendingValidationScroll() {
    if (!pending) {
        return;
    }

    scheduleScroll();
}
