import { describe, expect, it, vi, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { useFailedJobs } from '../useFailedJobs'
import { queueOutcome, resetFakeRequests, sentRequests } from './support/fakeInertiaRequests'

vi.mock('@inertiajs/vue3', async () => {
  const { fakeUseHttp } = await import('./support/fakeInertiaRequests')

  return { useHttp: fakeUseHttp, router: { flash: vi.fn() } }
})

function failedJob(uuid: string) {
  return {
    uuid,
    name: 'App\\Jobs\\RecalculateAura',
    connection: 'database',
    queue: 'default',
    failed_at: '2026-12-01T10:00:00.000000Z',
    message: 'RuntimeException: Boom',
    details: '#0 {main}'
  }
}

beforeEach(() => {
  resetFakeRequests()
  vi.stubGlobal(
    'route',
    vi.fn(
      (name: string, params: Record<string, string>) =>
        `${name}?${new URLSearchParams(Object.entries(params)).toString()}`
    )
  )
})

describe('useFailedJobs', () => {
  describe('reload', () => {
    it('loads the first page with only the filters that are set', async () => {
      // Given
      queueOutcome({ data: { data: [], next_page_url: null } })
      const { queue, jobs, nextPageUrl, reload } = useFailedJobs()
      queue.value = 'mail'
      await nextTick()
      resetFakeRequests()
      queueOutcome({
        data: { data: [failedJob('first')], next_page_url: 'admin.failed-jobs?queue=mail&page=2' }
      })

      // When
      await reload()

      // Then
      expect(sentRequests).toEqual([
        expect.objectContaining({ url: 'admin.failed-jobs?queue=mail' })
      ])
      expect(jobs.value).toEqual([failedJob('first')])
      expect(nextPageUrl.value).toBe('admin.failed-jobs?queue=mail&page=2')
    })

    it('reports a list that could not be loaded', async () => {
      // Given
      queueOutcome({ failure: 'network' })
      const { hasLoadError, isLoading, reload } = useFailedJobs()

      // When
      await reload()

      // Then
      expect(hasLoadError.value).toBe(true)
      expect(isLoading.value).toBe(false)
    })
  })
})
