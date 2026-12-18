/** Full-page navigation to another site (e.g. a gateway's hosted checkout). Wrapped so tests can observe it. */
export const browser = {
  leaveTo(url: string) {
    window.location.assign(url)
  },
}
