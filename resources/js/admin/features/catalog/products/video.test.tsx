import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import * as mediaApi from '@/features/catalog/media/api';
import { demoVideo } from '@/features/media/fixtures';
import { renderApp } from '@/test/renderApp';
import type { Product } from './api';
import { owner, product, productApi, sentBody, variant } from './fixtures';

beforeAll(() => {
    // jsdom has no <dialog> methods.
    HTMLDialogElement.prototype.showModal ??= function showModal(this: HTMLDialogElement) {
        this.setAttribute('open', '');
    };
    HTMLDialogElement.prototype.close ??= function close(this: HTMLDialogElement) {
        this.removeAttribute('open');
    };
});

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
    localStorage.clear();
});

const simple: Product = { ...product, type: 'simple', options: [], variants: [variant(100, [10, 20], { attribute_values: [], price: '1850.00', cost_price: '1120.00' })], relations: [] };
const uploaded = { url: 'https://cdn.example/products/videos/42/a.mp4', name: 'toy-demo.mp4', size_bytes: 2097152 };
const mp4 = (name = 'toy-demo.mp4') => new File(['x'], name, { type: 'video/mp4' });

/** A server that remembers the product's video. */
function server(start: Product) {
    const state = { product: start };
    vi.spyOn(mediaApi, 'uploadVideo').mockImplementation(() => {
        state.product = { ...state.product, video_file: uploaded };
        return Promise.resolve({ video_file: uploaded });
    });
    const calls = productApi(owner, (url, init) => {
        if (url.endsWith('/products/42/images')) return { status: 200, body: { data: [] } };
        if (url.endsWith('/products/42') && init?.method === 'PUT' && JSON.parse(String(init.body)).remove_video) state.product = { ...state.product, video_file: null };
        if (url.endsWith('/products/42')) return { status: 200, body: state.product };
        return undefined;
    });
    return calls;
}

const images = () => screen.findByRole('region', { name: 'Product images' });

describe('product video in the image list', () => {
    it('uploads a video through the image drop area as a tile, one per product', async () => {
        server(simple);
        renderApp('/products/42');
        const region = within(await images());
        const input = await region.findByTestId('image-file-input');

        fireEvent.change(input, { target: { files: [mp4(), mp4('second.mp4')] } });
        expect(await region.findByText('One video per product. Remove the current one first.')).toBeTruthy();
        expect(await region.findByLabelText('Product video')).toBeTruthy();
        expect(mediaApi.uploadVideo).toHaveBeenCalledTimes(1);
    });

    it('deletes the video without a dialog, only with the save, and can undo it', async () => {
        const calls = server({ ...simple, video_file: uploaded });
        renderApp('/products/42');
        const region = within(await images());
        const remove = { name: 'Remove the video' };

        fireEvent.click(await region.findByRole('button', remove));
        expect(region.queryByLabelText('Product video')).toBeNull();
        expect(screen.queryByRole('dialog')).toBeNull();
        expect(region.getByText(/The video will be deleted when you save/, { selector: '[role=status] p' })).toBeTruthy();
        fireEvent.click(region.getByRole('button', { name: 'Undo' }));
        expect(region.getByLabelText('Product video')).toBeTruthy();
        expect(calls.mock.calls.some(([url, init]) => String(url).endsWith('/video') || init?.method === 'PUT')).toBe(false);

        await new Promise((resolve) => setTimeout(resolve, 550)); // past the double-click guard
        fireEvent.click(region.getByRole('button', remove));
        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
        await waitFor(() => expect(sentBody(calls, 'PUT')).toMatchObject({ remove_video: true }));
        await waitFor(() => expect(region.queryByText(/The video will be deleted/, { selector: '[role=status] p' })).toBeNull());
        expect(region.queryByLabelText('Product video')).toBeNull();
    });

    it('keeps a video uploaded after the old one was deleted', async () => {
        const calls = server({ ...simple, video_file: { ...uploaded, name: 'old.mp4' } });
        renderApp('/products/42');
        const region = within(await images());
        fireEvent.click(await region.findByRole('button', { name: 'Remove the video' }));
        fireEvent.change(region.getByTestId('image-file-input'), { target: { files: [mp4()] } });
        expect(await region.findByText('toy-demo.mp4')).toBeTruthy();

        fireEvent.change(screen.getByLabelText(/^Name \(English\)/), { target: { value: 'Renamed' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
        await waitFor(() => expect(sentBody(calls, 'PUT')).toMatchObject({ name: 'Renamed' }));
        expect(sentBody(calls, 'PUT')).not.toHaveProperty('remove_video');
    });

    it('adds a video link as a tile and sends it with the document', async () => {
        const calls = server(simple);
        renderApp('/products/42');
        const region = within(await images());

        fireEvent.click(await region.findByRole('button', { name: 'Add a video link' }));
        fireEvent.change(region.getByLabelText('Video link'), { target: { value: ' https://youtu.be/Abc_def-123 ' } });
        fireEvent.keyDown(region.getByLabelText('Video link'), { key: 'Enter' });

        expect(region.getByText('https://youtu.be/Abc_def-123')).toBeTruthy();
        expect(region.queryByRole('button', { name: 'Add a video link' })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
        await waitFor(() => expect(sentBody(calls, 'PUT')).toMatchObject({ video_url: 'https://youtu.be/Abc_def-123' }));
    });

    it('moves among the images by drag and by keyboard, and saves its place with the product', async () => {
        const image = (id: number, position: number) => ({
            id, position, variant_id: null, url: '/i.webp', urls: { thumb: '/i.webp', medium: null, large: null }, srcset: { webp: null, avif: null },
            width: 1200, height: 1200, processing_status: 'ready', alt_text: 'a', alt_text_bn: 'আ', is_primary: position === 0,
        });
        const data = [image(1, 0), image(2, 1)];
        const body = { ...simple, video_file: uploaded };
        const calls = productApi(owner, (url) => {
            if (url.endsWith('/images')) return { status: 200, body: { data } };
            return url.endsWith('/products/42') ? { status: 200, body } : undefined;
        });
        renderApp('/products/42');
        const region = within(await images());
        await region.findByRole('button', { name: 'Delete image 2' });
        const order = () => region.getAllByRole('button', { name: /^Reorder/ }).map((b) => /image \d|video/.exec(b.getAttribute('aria-label') ?? '')?.[0]);
        expect(order()).toEqual(['image 1', 'image 2', 'video']);

        const dataTransfer = { types: [], effectAllowed: '' };
        const tile = (name: string | RegExp) => region.getByRole('button', { name }).closest('li')!;
        fireEvent.dragStart(tile(/^Reorder the video/), { dataTransfer });
        fireEvent.drop(tile('Delete image 1'), { dataTransfer });
        expect(order()).toEqual(['video', 'image 1', 'image 2']);

        const handle = region.getByRole('button', { name: /^Reorder the video/ });
        fireEvent.keyDown(handle, { key: ' ' });
        fireEvent.keyDown(handle, { key: 'ArrowRight' });
        expect(order()).toEqual(['image 1', 'video', 'image 2']);
        expect(region.getByText(/The new order will be saved when you save/)).toBeTruthy();
        expect(calls.mock.calls.some(([url, init]) => String(url).endsWith('/reorder') || init?.method === 'PUT')).toBe(false);

        fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
        await waitFor(() => expect(sentBody(calls, 'PUT')).toMatchObject({ image_order: [1, 2], video_position: 1 }));
    });

    it('replaces the video a product already has, without removing it first', async () => {
        server({ ...simple, video_file: { ...uploaded, name: 'old.mp4' } });
        renderApp('/products/42');
        const region = within(await images());
        expect(await region.findByText('old.mp4')).toBeTruthy();
        expect(region.getByRole('button', { name: 'Replace the video' })).toBeTruthy();
        const input = region.getByTestId('image-file-input') as HTMLInputElement;
        expect(input.accept).toContain('video/mp4');

        fireEvent.change(input, { target: { files: [new File(['x'], 'capcut.mov', { type: 'video/quicktime' })] } });
        expect(await region.findByText('toy-demo.mp4')).toBeTruthy();
        expect(region.queryByText('old.mp4')).toBeNull();
        expect(mediaApi.uploadVideo).toHaveBeenCalledTimes(1);
    });

    it('takes a library video through "Choose from library"', async () => {
        const calls = productApi(owner, (url, init) => {
            if (url.endsWith('/products/42/images')) return { status: 200, body: { data: [] } };
            if (url.endsWith('/products/42/video') && init?.method === 'POST') return { status: 200, body: { video_file: { url: demoVideo.public_url, name: demoVideo.filename, size_bytes: 1 } } };
            if (url.endsWith('/media/folders')) return { status: 200, body: { data: [] } };
            if (url.includes('/media?')) return { status: 200, body: { data: [demoVideo], meta: { path: '', per_page: 24, next_cursor: null, prev_cursor: null, total: 1 } } };
            return url.endsWith('/products/42') ? { status: 200, body: simple } : undefined;
        });
        renderApp('/products/42');
        const region = within(await images());
        fireEvent.click(await region.findByRole('button', { name: 'Choose from library' }));
        fireEvent.click(await screen.findByRole('button', { name: /toy-demo\.mp4/ }));
        fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: /^Insert/ }));

        await waitFor(() => expect(region.getByLabelText('Product video')).toBeTruthy());
        const sent = calls.mock.calls.find(([url, init]) => String(url).endsWith('/products/42/video') && init?.method === 'POST');
        expect(JSON.parse(String(sent?.[1]?.body))).toEqual({ media_id: 45 });
    });

    it('holds a video chosen for a new product', async () => {
        server(simple);
        renderApp('/products/new');

        fireEvent.change(await screen.findByTestId('video-file-input'), { target: { files: [mp4()] } });
        expect(screen.getByText('toy-demo.mp4')).toBeTruthy();
        expect(mediaApi.uploadVideo).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Remove the video' }));
        expect(screen.queryByText('toy-demo.mp4')).toBeNull();
    });
});
