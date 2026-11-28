/** The parts of a JSON:API list response the forum code reads. */
export interface ApiList<A> {
  data: { id: string; attributes: A }[];
  links?: { next?: string };
}

/** One resource in a JSON:API response. */
export interface ApiItem<A> {
  data: { id: string; attributes: A };
}
