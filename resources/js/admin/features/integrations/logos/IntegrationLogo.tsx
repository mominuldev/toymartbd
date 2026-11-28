import googleAnalyticsLogo from './google-analytics.svg';
import googleSearchConsoleLogo from './google-search-console.svg';
import googleTagManagerLogo from './google-tag-manager.svg';
import messengerLogo from './messenger.svg';
import metaLogo from './meta.svg';
import whatsappLogo from './whatsapp.svg';

/** Integrations hub item keys (IntegrationHub.php) → the service's own mark. */
const logos: Record<string, string> = {
    whatsapp: whatsappLogo,
    messenger: messengerLogo,
    meta_capi: metaLogo,
    ga4: googleAnalyticsLogo,
    gtm: googleTagManagerLogo,
    search_console: googleSearchConsoleLogo,
};

export function hasIntegrationLogo(key: string): boolean {
    return key in logos;
}

/**
 * A messaging or marketing service's own mark (Figma `logo/whatsapp` 613:2705, `logo/messenger`
 * 613:2708, `logo/meta` 613:2711, `logo/google-analytics` 613:2714, `logo/google-tag-manager`
 * 613:2717, `logo/google-search-console` 613:2720) on its Integrations hub card. Full-colour
 * vectors on a transparent ground, shown on a bg/surface tile. Source: ./LICENSE.md.
 */
export function IntegrationLogo({ code, className = 'size-6' }: { code: string; className?: string }) {
    const src = logos[code];
    return src ? <img src={src} alt="" aria-hidden className={`shrink-0 object-contain ${className}`} /> : null;
}
