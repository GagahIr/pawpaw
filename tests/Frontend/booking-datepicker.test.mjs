import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const source = (await readFile(new URL('../../resources/js/booking-datepicker.js', import.meta.url), 'utf8')).replace(/^import flatpickr[^\n]*\n/, '');

function createNode() {
    return {
        children: [], listeners: new Map(), value: '',
        setAttribute() {},
        addEventListener(name, callback) { this.listeners.set(name, callback); },
        replaceChildren(...nodes) { this.children = nodes; },
        append(node) { this.children.push(node); },
    };
}

function loadCalendar() {
    const listeners = new Map();
    const hooks = new Map();
    const instances = [];
    const fields = [];
    const createField = (model = 'bookingDate') => {
        const input = { value: '2026-11-17' };
        const label = {};
        const field = {
            dataset: { model, value: '2026-11-17', min: '2026-11-17', max: '2026-12-17', label: 'Tanggal check-in' },
            isConnected: true,
            querySelector: (selector) => selector === 'label' ? label : input,
        };
        fields.push(field);
        return field;
    };
    const flatpickr = (input, options) => {
        const parseDate = (value) => value ? new Date(`${value}T00:00:00`) : undefined;
        const monthHeader = createNode();
        const instance = {
            input, options, config: { minDate: parseDate(options.minDate), maxDate: parseDate(options.maxDate) },
            altInput: { setAttribute() {} },
            calendarContainer: {
                classList: { add() {} }, setAttribute() {}, prepend() {},
                querySelector(selector) {
                    return selector === '.flatpickr-current-month' ? monthHeader : monthHeader.children.find((node) => node.className === 'pawpaw-calendar-year');
                },
            },
            currentYear: (parseDate(options.defaultDate || options.minDate) || new Date()).getFullYear(),
            changeYear(year) { this.currentYear = year; options.onYearChange([], '', this); },
            parseDate, updates: [], destroyed: false,
            set(key, value) { this.config[key] = key === 'disable' ? value : parseDate(value); this.updates.push([key, value]); },
            setDate(value, triggerChange, format) { this.input.value = value; this.updates.push(['date', value, triggerChange, format]); },
            destroy() { this.destroyed = true; },
        };
        instances.push(instance);
        options.onReady([], '', instance);
        return instance;
    };
    const context = vm.createContext({
        flatpickr,
        document: {
            readyState: 'complete',
            querySelectorAll: () => fields.filter((field) => field.isConnected),
            addEventListener: (name, callback) => listeners.set(name, callback),
            createElement: createNode,
        },
        window: { Livewire: { hook: (name, callback) => hooks.set(name, callback) } },
    });
    vm.runInContext(source, context);
    return { createField, instances, refresh: () => hooks.get('morphed')(), navigate: () => listeners.get('livewire:navigating')() };
}

test('a field added by Livewire initializes once and survives subsequent morphs', () => {
    const page = loadCalendar();
    page.createField();
    page.refresh();
    page.refresh();
    assert.equal(page.instances.length, 1);
    assert.equal(page.instances[0].options.disableMobile, true);
    assert.equal(page.instances[0].options.locale.months.longhand[10], 'November');
    assert.equal(page.instances[0].updates.length, 0);
});

test('server date and bounds updates reach the existing calendar without sending another change', () => {
    const page = loadCalendar();
    const field = page.createField('endDate');
    page.refresh();
    field.dataset.value = '2026-11-21';
    field.dataset.min = '2026-11-19';
    field.dataset.max = '2026-12-19';
    page.refresh();
    const instance = page.instances[0];
    assert.equal(instance.input.value, '2026-11-21');
    assert.deepEqual(Array.from(instance.updates[2]), ['date', '2026-11-21', false, 'Y-m-d']);
    assert.equal(instance.config.minDate.getDate(), 19);
    assert.equal(instance.config.maxDate.getMonth(), 11);
    assert.equal(page.instances.length, 1);
});

test('clearing a server date clears the displayed selection without firing a change', () => {
    const page = loadCalendar();
    const field = page.createField('endDate');
    page.refresh();
    field.dataset.value = '';
    page.refresh();
    const update = page.instances[0].updates.at(-1);
    assert.equal(update[0], 'date');
    assert.equal(update[1].length, 0);
    assert.equal(update[2], false);
});

test('removed fields and navigation destroy calendar instances', () => {
    const page = loadCalendar();
    const field = page.createField();
    page.createField('endDate');
    page.refresh();
    field.isConnected = false;
    page.refresh();
    assert.equal(page.instances[0].destroyed, true);
    assert.equal(page.instances[1].destroyed, false);
    page.navigate();
    assert.equal(page.instances[1].destroyed, true);
});

test('month and year controls follow the permitted booking window', () => {
    const page = loadCalendar();
    const field = page.createField();
    field.dataset.max = '2027-02-15';
    page.refresh();
    const instance = page.instances[0];
    const yearSelect = instance.calendarContainer.querySelector('.pawpaw-calendar-year');
    assert.equal(instance.options.monthSelectorType, 'dropdown');
    assert.deepEqual(yearSelect.children.map((option) => option.value), ['2026', '2027']);
    yearSelect.value = '2027';
    yearSelect.listeners.get('change')();
    assert.equal(instance.currentYear, 2027);
    assert.equal(instance.input.value, '2026-11-17');
});

test('year options update when the server narrows the allowed dates', () => {
    const page = loadCalendar();
    const field = page.createField();
    field.dataset.max = '2027-02-15';
    page.refresh();
    field.dataset.max = '2026-12-17';
    page.refresh();
    const yearSelect = page.instances[0].calendarContainer.querySelector('.pawpaw-calendar-year');
    assert.deepEqual(yearSelect.children.map((option) => option.value), ['2026']);
});


test('closed vendor weekdays are disabled for visit, check-in and check-out calendars', () => {
    const page = loadCalendar();
    const checkIn = page.createField();
    const checkOut = page.createField('endDate');
    for (const field of [checkIn, checkOut]) field.dataset.closedWeekdays = '[0,6]';
    page.refresh();
    for (const instance of page.instances) {
        const isClosed = instance.options.disable[0];
        assert.equal(isClosed(new Date('2026-11-21T12:00:00')), true);
        assert.equal(isClosed(new Date('2026-11-22T12:00:00')), true);
        assert.equal(isClosed(new Date('2026-11-23T12:00:00')), false);
    }
});

test('calendar refresh updates closures without recreating the picker', () => {
    const page = loadCalendar();
    const field = page.createField();
    field.dataset.closedWeekdays = '[0,6]';
    page.refresh();
    field.dataset.closedWeekdays = '[3]';
    page.refresh();
    const isClosed = page.instances[0].config.disable[0];
    assert.equal(isClosed(new Date('2026-11-25T12:00:00')), true);
    assert.equal(isClosed(new Date('2026-11-21T12:00:00')), false);
    assert.equal(page.instances.length, 1);
});


test('history filters allow past dates and year navigation without booking restrictions', () => {
    const page = loadCalendar();
    const from = page.createField('dateFrom');
    from.dataset.min = '';
    from.dataset.max = '';
    from.dataset.value = '';
    page.refresh();
    const instance = page.instances[0];
    const years = instance.calendarContainer.querySelector('.pawpaw-calendar-year').children.map((option) => Number(option.value));
    assert.ok(years.includes(new Date().getFullYear() - 1));
    assert.ok(years.includes(new Date().getFullYear() + 1));
    assert.equal(instance.options.disable[0](new Date('2025-11-22T12:00:00')), false);
    assert.equal(instance.config.minDate, undefined);
    assert.equal(instance.config.maxDate, undefined);
});
