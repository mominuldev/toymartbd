import { FileVideoIcon, FilePdfIcon, type IconProps } from '@phosphor-icons/react';

/** The glyph of a library file that has no picture of its own: a video, else a PDF. */
export function KindIcon({ kind, ...props }: IconProps & { kind: string }) {
    const Glyph = kind === 'video' ? FileVideoIcon : FilePdfIcon;
    return <Glyph weight="fill" aria-hidden {...props} />;
}
