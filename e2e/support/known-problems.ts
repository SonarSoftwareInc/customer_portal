/**
 * Things the browser complains about today on a portal that otherwise works.
 * The smoke tests (tests/*\/smoke.spec.ts) ignore exactly these, so that they
 * still fail on anything new; each has a `test.fixme` there describing the
 * page as it should be. Delete an entry when the problem is fixed.
 */
export const KNOWN_PROBLEMS: { pattern: RegExp; reason: string }[] = [
    {
        pattern: /img-src blocked data .*tinymce|Loading the image 'data:image\/svg\+xml.*tinymce/,
        reason:
            'The rich text editor on /settings (TinyMCE) draws part of its toolbar with a data: image, which the ' +
            "Content Security Policy's img-src 'self' blocks.",
    },
    {
        pattern: /Permissions policy violation: unload is not allowed.*tinymce/,
        reason: 'The bundled TinyMCE registers an unload handler, which current Chromium no longer allows.',
    },
]

export function isKnownProblem(problem: string): boolean {
    return KNOWN_PROBLEMS.some(({ pattern }) => pattern.test(problem))
}
