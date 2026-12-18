import { render } from '@testing-library/react'
import { App } from '../app/App'

/** Renders the whole application at a URL (browser router reads window.location). */
export function renderApp(path = '/') {
  window.history.pushState({}, '', path)
  return render(<App />)
}
