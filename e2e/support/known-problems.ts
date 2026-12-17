/**
 * Things the browser complains about today on a portal that otherwise works.
 * The smoke tests (tests/*\/smoke.spec.ts) ignore exactly these, so that they
 * still fail on anything new; each has a `test.fixme` there describing the
 * page as it should be. Delete an entry when the problem is fixed.
 */
export const KNOWN_PROBLEMS: { pattern: RegExp; reason: string }[] = [
    {
        pattern: /\/assets\/libs\/highlight\/highlight\.pack\.min\.js/,
        reason:
            'resources/views/layouts/partials/js.blade.php loads /assets/libs/highlight/highlight.pack.min.js on ' +
            'every page, but the file in public/ is called highlight.min.js, so every page has a 404.',
    },
    {
        pattern: /script-src-attr blocked inline on \/portal\/billing(\/transaction)?$|inline event handler.*\/portal\/billing(\/transaction(\?page=\d+)?)?\)$/,
        reason:
            'resources/views/pages/billing/index.blade.php gives the buttons of a bank account row onClick="..." ' +
            'attributes, which the Content Security Policy blocks. The buttons still submit their forms.',
    },
    {
        pattern: /script-src-attr blocked inline on \/portal\/data_usage\/top_off$|inline event handler.*\/portal\/data_usage\/top_off\)$/,
        reason:
            'resources/views/pages/data_usage/add_top_off.blade.php uses onchange="..." and onclick="..." ' +
            'attributes, which the Content Security Policy blocks, so the cost shown never follows the quantity.',
    },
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
