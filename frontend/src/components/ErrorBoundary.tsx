import { Component, type ErrorInfo, type ReactNode } from 'react'

interface Props {
  children: ReactNode
}

interface State {
  hasError: boolean
  error?: Error
}

export class ErrorBoundary extends Component<Props, State> {
  state: State = { hasError: false }

  static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error('Unhandled UI error:', error, info)
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-2 p-8 text-center">
          <h1 className="text-xl font-semibold">Đã có lỗi xảy ra</h1>
          <p className="text-muted-foreground text-sm">
            {this.state.error?.message ?? 'Vui lòng tải lại trang.'}
          </p>
        </div>
      )
    }

    return this.props.children
  }
}
