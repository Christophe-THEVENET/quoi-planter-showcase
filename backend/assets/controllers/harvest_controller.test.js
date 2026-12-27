// @vitest-environment jsdom
import { Application } from '@hotwired/stimulus';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import HarvestController from './harvest_controller.js';

const chip = (id, name) => `<li data-due>
    <span data-due-name>${name}</span>
    <button data-entry-id="${id}" data-plant-name="${name}" data-action="harvest#dismiss"></button>
</li>`;

const section = () => document.querySelector('section');
const names = () => [...document.querySelectorAll('[data-due-name]')].map((name) => name.textContent);
const dismiss = (name) => document.querySelector(`[data-plant-name="${name}"]`).click();

describe('« Que récolter maintenant ? »', () => {
    let app;
    let fetch;
    let toasts;

    const collect = ({ detail }) => toasts.push(detail);

    beforeEach(async () => {
        document.body.innerHTML = `<section data-controller="harvest">
            <ul>${chip(1, 'Radis')}${chip(2, 'Laitue')}${chip(3, 'Brocoli')}</ul>
        </section>`;
        toasts = [];
        window.addEventListener('qp:toast', collect);
        fetch = vi.fn().mockResolvedValue({ ok: true });
        vi.stubGlobal('fetch', fetch);

        app = Application.start();
        app.register('harvest', HarvestController);
        await vi.waitFor(() => expect(app.controllers).toHaveLength(1));
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
        window.removeEventListener('qp:toast', collect);
        app.unload('harvest');
        app.stop();
        vi.unstubAllGlobals();
    });

    it("n'envoie rien tant que l'on peut encore annuler", () => {
        dismiss('Laitue');
        vi.runAllTimers();

        expect(names()).toEqual(['Radis', 'Brocoli']);
        expect(toasts[0]).toMatchObject({ message: 'Rappel de récolte écarté : Laitue', actionLabel: 'Annuler' });
        expect(fetch).not.toHaveBeenCalled();

        toasts[0].onExpire();
        expect(fetch).toHaveBeenCalledOnce();
        expect(fetch.mock.calls[0]).toEqual([
            '/api/potager/2/rappel-recolte',
            expect.objectContaining({ method: 'DELETE' }),
        ]);
    });

    it('remet la pilule à sa place quand on annule', () => {
        dismiss('Laitue');
        vi.runAllTimers();
        toasts[0].onAction();

        expect(names()).toEqual(['Radis', 'Laitue', 'Brocoli']);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('remet la pilule à sa place quand sa voisine est partie aussi', () => {
        dismiss('Radis');
        dismiss('Laitue');
        vi.runAllTimers();
        toasts[0].onAction();

        expect(names()).toEqual(['Radis', 'Brocoli']);
    });

    it.each([[[0, 1]], [[1, 0]]])("garde l'ordre des échéances, voisines rétablies dans l'ordre %j", (undone) => {
        dismiss('Laitue');
        vi.runAllTimers();
        dismiss('Radis');
        vi.runAllTimers();
        undone.forEach((index) => toasts[index].onAction());

        expect(names()).toEqual(['Radis', 'Laitue', 'Brocoli']);
    });

    it("n'ouvre qu'un toast pour un double appui", () => {
        dismiss('Laitue');
        dismiss('Laitue');

        expect(toasts).toHaveLength(1);
    });

    it('referme la section avec la dernière pilule et la rouvre si on annule', () => {
        ['Radis', 'Laitue', 'Brocoli'].forEach(dismiss);
        vi.runAllTimers();
        expect(section().hidden).toBe(true);

        toasts[2].onAction();
        expect(section().hidden).toBe(false);
    });

    it('envoie ce qui attendait quand la page se ferme, une seule fois', () => {
        dismiss('Radis');
        window.dispatchEvent(new Event('pagehide'));
        window.dispatchEvent(new Event('pagehide'));

        expect(fetch).toHaveBeenCalledOnce();
        expect(fetch.mock.calls[0][1]).toMatchObject({ method: 'DELETE', keepalive: true });
    });
});
