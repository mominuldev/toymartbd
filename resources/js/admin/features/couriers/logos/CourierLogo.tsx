import { TruckIcon } from '@phosphor-icons/react';
import carrybeeLogo from './carrybee.png';
import ecourierLogo from './ecourier.png';
import paperflyLogo from './paperfly.png';
import pathaoLogo from './pathao.png';
import redxLogo from './redx.svg';
import steadfastLogo from './steadfast.png';

export type CourierLogoCode = 'pathao' | 'steadfast' | 'redx' | 'carrybee' | 'paperfly' | 'ecourier';

const logos: Record<CourierLogoCode, string> = { pathao: pathaoLogo, steadfast: steadfastLogo, redx: redxLogo, carrybee: carrybeeLogo, paperfly: paperflyLogo, ecourier: ecourierLogo };

export function isCourierLogoCode(code: string): code is CourierLogoCode {
    return code in logos;
}

/**
 * Each courier's own mark (Figma `logo/pathao` 613:2686, `logo/steadfast` 613:2688, `logo/redx`
 * 613:2690; Carrybee's own favicon; Paperfly's and eCourier's own site icons, see ./LICENSE.md), wherever a courier card shows its provider. Full-colour files on a transparent
 * ground, so they sit on a bg/surface tile in either theme. Source: ./LICENSE.md.
 *
 * A courier with no approved mark in the Figma file shows the neutral truck icon — never a
 * hand-drawn copy of someone's trademark.
 */
export function CourierLogo({ code, className = 'size-6' }: { code: string | null | undefined; className?: string }) {
    if (!code || !isCourierLogoCode(code)) {
        return <TruckIcon aria-hidden weight="fill" className={`shrink-0 text-fg-secondary ${className}`} />;
    }
    return <img src={logos[code]} alt="" aria-hidden className={`shrink-0 object-contain ${className}`} />;
}
