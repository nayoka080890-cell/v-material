import { useEffect, useState } from 'react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import api from '@/lib/api'

type ApiStatus = 'checking' | 'online' | 'offline'

export function HomePage() {
  const [status, setStatus] = useState<ApiStatus>('checking')

  useEffect(() => {
    api
      .get('/up')
      .then(() => setStatus('online'))
      .catch(() => setStatus('offline'))
  }, [])

  return (
    <Card className="max-w-md">
      <CardHeader>
        <CardTitle>Trạng thái hệ thống</CardTitle>
      </CardHeader>
      <CardContent>
        <p>
          Backend:{' '}
          {status === 'checking' && 'Đang kiểm tra...'}
          {status === 'online' && '✅ Hoạt động'}
          {status === 'offline' && '❌ Không kết nối được'}
        </p>
      </CardContent>
    </Card>
  )
}
