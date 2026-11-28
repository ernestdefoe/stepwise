import app from 'flarum/common/app';
import extractText from 'flarum/common/utils/extractText';

/** A translator for one group of keys, returning plain text: `const t = trans('ernestdefoe-stepwise.forum.card.')`. */
export function trans(prefix: string): (key: string, params?: Record<string, string | number>) => string {
  return (key, params = {}) => extractText(app.translator.trans(prefix + key, params));
}
