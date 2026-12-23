/**
 * Things the browser complains about today on a portal that otherwise works.
 * The smoke tests (tests/*\/smoke.spec.ts) ignore exactly these, so that they
 * still fail on anything new; each has a `test.fixme` there describing the
 * page as it should be. Delete an entry when the problem is fixed.
 */
export const KNOWN_PROBLEMS: { pattern: RegExp; reason: string }[] = [
    {
        pattern: /img-src blocked data on \/settings|Loading the image 'data:image\/svg\+xml.*\/settings\)/,
        reason:
            'The rich text editor on /settings (HugeRTE) draws part of its toolbar with a data: image, which the ' +
            "Content Security Policy's img-src 'self' blocks.",
    },
]

export function isKnownProblem(problem: string): boolean {
    return KNOWN_PROBLEMS.some(({ pattern }) => pattern.test(problem))
}
