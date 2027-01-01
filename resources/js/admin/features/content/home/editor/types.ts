import type { Schema } from '@toymart/api-types';
import type { MediaThumb } from '../BlockForm';
import type { BlockType, CmsBlock, CmsHomeDraft, CmsLayoutVersion, LayoutBase } from '../api';
import type { PanelTab } from '../SettingsPanel';
import type { VideoLengthInfo } from '../SectionForms';

/*
 * Page Builder v2: the shapes the editor core and the panels share.
 *
 * API shapes come from the OpenAPI document (rule 27); only what it cannot express is narrowed here:
 * a section's `type` and its free-form `content`. See docs/api/cms-blocks-draft.md and
 * docs/api/cms-blocks-publishing.md.
 */

// ── The document held in the browser ─────────────────────────────────────────────────────────

/** One section as `PUT {base}/draft` takes it. `uuid` is its only identity in the editor. */
export type EditorBlock = Pick<
    CmsBlock,
    'uuid' | 'type' | 'label' | 'is_enabled' | 'show_en' | 'show_bn' | 'show_mobile' | 'show_desktop' | 'starts_at' | 'ends_at'
> & { content: Record<string, unknown> };

/** What may change on a section after it is created: everything but its identity and type. */
export type EditorBlockPatch = Partial<Omit<EditorBlock, 'uuid' | 'type'>>;

export type EditorProblem = {
    uuid: string | null;
    /**
     * Relative to the section's `content` (`slides.0.headline`), as the API's checks name it. A
     * problem with one of the section's own settings has the setting's name: `label`, `show_en`,
     * `show_mobile`, `starts_at`, `ends_at` … (`isSetting` in problems.ts).
     */
    path: string | null;
    message: string;
    severity: 'error' | 'warning';
    label?: string | null;
};

/** Opens and focuses the field for a content path. `at` makes a repeated request a new one. */
export type FieldFocus = { path: string; at: number };

/** A point in the browser window's own coordinates (`clientX`, `clientY`). */
export type Point = { x: number; y: number };

// ── API ──────────────────────────────────────────────────────────────────────────────────────

export type PersonRef = { id: number; name: string };

/** A publication that waits for its time; one that failed is no longer here but a page-level warning of the check. */
export type Schedule = Schema<'CmsLayoutSchedule'>;

/** `GET {base}`, the 200 of `PUT {base}/draft`, and the `draft` member of a 409 `draft-conflict`. */
export type LayoutDraftState = CmsHomeDraft;

/** `PUT {base}/draft`. Array order is the page order. */
export type SaveDraftInput = Omit<Schema<'SaveCmsLayoutDraftRequest'>, 'blocks'> & { blocks: EditorBlock[] };

/** `POST {base}/lock`. */
export type LockState = Schema<'CmsLayoutLock'>;

/** One finding of `GET {base}/check`. `path` is a content path or a setting, as in `EditorProblem`. */
export type Problem = Omit<Schema<'CmsLayoutCheck'>['errors'][number], 'type'> & { type: BlockType | null };

export type ComparisonRef = { uuid: string; type: BlockType; label: string | null };
/** `path` is a setting (`is_enabled`, `starts_at`) or `content.…`. */
export type ComparisonChange = { path: string; from: unknown; to: unknown };
/** `GET {base}/compare`, and `changes` of the check. */
export type Comparison = {
    added: ComparisonRef[];
    removed: ComparisonRef[];
    /** `from` and `to` count from 1. */
    moved: Array<ComparisonRef & { from: number; to: number }>;
    changed: Array<ComparisonRef & { changes: ComparisonChange[] }>;
};

/** `GET {base}/check`. `changes` is null on the first publication. */
export type CheckResult = Omit<Schema<'CmsLayoutCheck'>, 'errors' | 'warnings' | 'changes'> & {
    errors: Problem[];
    warnings: Problem[];
    changes: Comparison | null;
};

/** One side of `GET {base}/compare`. */
export type CompareSide = number | 'live' | 'draft';

// ── Panel props (agent 5 implements, LayoutBuilder renders) ──────────────────────────────────

export type SectionListProps = {
    blocks: EditorBlock[];
    selectedId: string | null;
    readOnly: boolean;
    problems: EditorProblem[];
    onSelect: (uuid: string) => void;
    onReorder: (uuids: string[]) => void;
    onToggle: (uuid: string) => void;
    onDuplicate: (uuid: string) => void;
    onRemove: (uuid: string) => void;
    /** Without `at` the section goes below the selected one. */
    onAdd: (type: BlockType, at?: number) => void;
    /** A library item is being dragged; `null` when the drag ends without a drop. */
    onLibraryDrag: (point: Point | null, type: BlockType) => void;
    onLibraryDrop: (point: Point, type: BlockType) => void;
};

export type SettingsPanelProps = {
    block: EditorBlock;
    tab: PanelTab;
    onTab: (tab: PanelTab) => void;
    /** The language the text fields show. */
    language: 'en' | 'bn';
    onLanguage: (language: 'en' | 'bn') => void;
    readOnly: boolean;
    problems: EditorProblem[];
    media: ReadonlyMap<number, MediaThumb>;
    videoLengths?: ReadonlyMap<string, VideoLengthInfo>;
    focus: FieldFocus | null;
    /** Every edit, typing included. Edits with the same `group` in quick succession are one undo step. */
    onChange: (uuid: string, patch: EditorBlockPatch, group?: string) => void;
    onDelete: (uuid: string) => void;
    onDuplicate: (uuid: string) => void;
};

export type PublishDialogProps = {
    base: LayoutBase;
    title: string;
    /** The version of the draft on screen. What is published must be what the person sees. */
    lockVersion: number;
    /** The check read a newer draft: load it. Resolves once it is on screen. */
    onOutdated: () => Promise<void>;
    onClose: () => void;
    onPublished: (version: CmsLayoutVersion) => void;
    onScheduled: (schedule: Schedule) => void;
    onProblems: (errors: EditorProblem[]) => void;
};

export type ProblemListProps = {
    problems: EditorProblem[];
    onOpen: (uuid: string | null, path: string | null) => void;
    onClose: () => void;
};

/** How replacing the draft ended. `unsaved`: not started, `outdated`: somebody saved first, `unread`: done, but not loaded here. */
export type ReplaceOutcome = 'done' | 'unsaved' | 'outdated' | 'unread';

export type VersionHistoryDialogProps = {
    base: LayoutBase;
    open: boolean;
    onClose: () => void;
    canManage: boolean;
    failedMessage: string;
    /** The draft holds work that is not live: ask before it is replaced. */
    unpublished: boolean;
    /** Saves the draft, lets `send` replace it on the server, and shows the result with one undo step back. */
    onReplace: (send: (lockVersion: number) => Promise<unknown>) => Promise<ReplaceOutcome>;
};
