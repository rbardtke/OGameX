/** The wiki's page summaries by page id, read at build time (vite.config.ts). */
declare module 'virtual:wiki-summaries' {
  const summaries: Record<string, string>
  export default summaries
}
