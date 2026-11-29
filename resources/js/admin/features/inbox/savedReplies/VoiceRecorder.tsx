import { useEffect, useRef, useState } from 'react';
import { MicrophoneIcon, StopIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { MAX_RECORD_SECONDS } from './api';

/**
 * Formats the recorder tries, best first: M4A (AAC) goes to every channel; Ogg Opus reaches WhatsApp; WebM
 * only Messenger and live chat unless the server converts it (inbox.media.ffmpeg). The browser picks the
 * first it can record.
 */
const PREFERRED = ['audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/webm'] as const;

export function recorderMimeType(isSupported: (type: string) => boolean): string | null {
    return PREFERRED.find((type) => isSupported(type)) ?? null;
}

type State = { kind: 'idle' } | { kind: 'recording'; startedAt: number } | { kind: 'done'; blob: Blob; url: string; durationMs: number } | { kind: 'error'; reason: 'denied' | 'unsupported' };

const clock = (ms: number) => {
    const total = Math.floor(ms / 1000);
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
};

/**
 * Records a voice note in the browser (MediaRecorder, mono, the microphone's own echo cancelling), at most
 * {@link MAX_RECORD_SECONDS}; plays it back; "Use this recording" hands the blob to the caller, which
 * uploads it. Nothing leaves the browser before that.
 */
export function VoiceRecorder({ onRecorded, disabled }: { onRecorded: (blob: Blob, durationMs: number) => void; disabled?: boolean }) {
    const { t } = useI18n();
    const [state, setState] = useState<State>({ kind: 'idle' });
    const [now, setNow] = useState(0);
    const recorder = useRef<MediaRecorder | null>(null);
    const stream = useRef<MediaStream | null>(null);
    const chunks = useRef<Blob[]>([]);
    const url = state.kind === 'done' ? state.url : null;

    const release = () => {
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
    };

    useEffect(() => () => release(), []);
    useEffect(() => () => (url ? URL.revokeObjectURL(url) : undefined), [url]);
    useEffect(() => {
        if (state.kind !== 'recording') return;
        const timer = window.setInterval(() => {
            const elapsed = Date.now() - state.startedAt;
            setNow(elapsed);
            if (elapsed >= MAX_RECORD_SECONDS * 1000) recorder.current?.stop();
        }, 250);
        return () => window.clearInterval(timer);
    }, [state]);

    const start = async () => {
        if (typeof MediaRecorder === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setState({ kind: 'error', reason: 'unsupported' });
            return;
        }
        const mimeType = recorderMimeType((type) => MediaRecorder.isTypeSupported(type));
        try {
            stream.current = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true } });
        } catch {
            setState({ kind: 'error', reason: 'denied' });
            return;
        }
        const rec = new MediaRecorder(stream.current, mimeType ? { mimeType } : undefined);
        const startedAt = Date.now();
        chunks.current = [];
        rec.ondataavailable = (e) => {
            if (e.data.size > 0) chunks.current.push(e.data);
        };
        rec.onstop = () => {
            release();
            const blob = new Blob(chunks.current, { type: rec.mimeType || mimeType || 'audio/webm' });
            setState({ kind: 'done', blob, url: URL.createObjectURL(blob), durationMs: Math.min(Date.now() - startedAt, MAX_RECORD_SECONDS * 1000) });
        };
        recorder.current = rec;
        rec.start();
        setNow(0);
        setState({ kind: 'recording', startedAt });
    };

    return (
        <div className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center gap-2">
                {state.kind === 'recording' ? (
                    <>
                        <Button type="button" size="sm" variant="outline" onClick={() => recorder.current?.stop()}>
                            <StopIcon size={16} aria-hidden />
                            {t('inboxMedia.record.stop')}
                        </Button>
                        <span role="status" className="t-admin-caption-strong text-feedback-danger tabular">
                            {t('inboxMedia.record.recording', { time: clock(now) })}
                        </span>
                    </>
                ) : (
                    <Button type="button" size="sm" variant="outline" disabled={disabled} onClick={() => void start()}>
                        <MicrophoneIcon size={16} aria-hidden />
                        {state.kind === 'done' ? t('inboxMedia.record.again') : t('inboxMedia.record.start')}
                    </Button>
                )}
                {state.kind === 'done' && (
                    <Button type="button" size="sm" disabled={disabled} onClick={() => onRecorded(state.blob, state.durationMs)}>
                        {t('inboxMedia.record.use')}
                    </Button>
                )}
            </div>
            {state.kind === 'done' && <audio controls src={state.url} className="w-full" aria-label={t('inboxMedia.preview.audio')} />}
            {state.kind === 'error' && <p className="t-admin-caption text-feedback-danger">{t(state.reason === 'denied' ? 'inboxMedia.record.denied' : 'inboxMedia.record.unsupported')}</p>}
            <p className="t-admin-caption text-fg-tertiary">{t('inboxMedia.record.limit', { minutes: MAX_RECORD_SECONDS / 60 })}</p>
        </div>
    );
}
