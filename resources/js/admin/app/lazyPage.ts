import { lazy, type ComponentType, type LazyExoticComponent } from 'react';

/**
 * Route-level code splitting (AUDIT F-2): each screen is its own chunk, fetched when its route
 * first renders. Navigations run in a transition (RouterProvider's default), so the current
 * screen stays up while the next one loads; only a cold deep link shows the Suspense fallback
 * (Shell's <main>, or RequireAuth's for the full-height screens outside the Shell). Login,
 * the Shell, the dashboard and the error/not-found screens stay in the main chunk.
 */
type PageOf<T> = T extends ComponentType<infer P> ? ComponentType<P> : never;

export function lazyPage<M, K extends keyof M>(load: () => Promise<M>, name: K): LazyExoticComponent<PageOf<M[K]>> {
    return lazy(() => load().then((module) => ({ default: module[name] as PageOf<M[K]> })));
}
