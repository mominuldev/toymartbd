/**
 * AI for growth — shared strings (notices, byline). Spread into `en` / `bn` in messages.ts.
 * Each AI feature has its own file (messages.aiSettings / aiAdvisor / aiCopy / aiInbox / aiRestock).
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western.
 */
export const aiEn = {
    'ai.byline': 'Written by {model}. Every figure comes from your reports — check before acting.',
    'ai.problem.not_configured.title': 'AI is not set up for this',
    'ai.problem.not_configured.body': 'Connect an AI provider and choose it for this feature in Integrations › AI assistant.',
    'ai.problem.cap_reached.title': 'This month’s AI budget is used up',
    'ai.problem.cap_reached.body': 'Raise the monthly cap in Integrations › AI assistant, or wait until the 1st.',
    'ai.problem.not_shared.title': 'This is not shared with AI',
    'ai.problem.not_shared.body': 'The figures or details this feature needs are switched off in Integrations › AI assistant › What the AI can see.',
    'ai.problem.no_quota.title': 'This model is not in your AI plan',
    'ai.problem.no_quota.body': 'The provider gives this key no quota for the chosen model — free Gemini keys have none for the Pro models. Choose a Flash model for this feature in Integrations › AI assistant, or turn on billing with the provider.',
    'ai.problem.unavailable.title': 'The AI could not answer just now',
    'ai.problem.unavailable.body': 'The provider did not give a usable answer. Nothing was changed. Try again in a moment.',
    'ai.problem.other.title': 'Something went wrong',
    'ai.problem.other.body': 'Nothing was changed. Try again in a moment.',
    'ai.problem.openSettings': 'Open AI settings',
    'ai.problem.retry': 'Try again',
} as const;
