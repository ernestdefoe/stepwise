/**
 * Scribe's editor is actually running here, not merely installed. Asking
 * whether its registry LOADED is the honest question: Scribe can be enabled
 * yet stood down (it does so when FoF Rich Text is on). `checkModule`, not
 * `get`: `get` throws for a missing module in debug mode.
 */
export function scribeEditorActive(): boolean {
  return typeof flarum !== 'undefined' && !!flarum.reg && flarum.reg.checkModule('ernestdefoe-scribe', 'registry') !== false;
}
