import { onMounted, ref, watch, type Ref } from 'vue'
import { debounce } from 'lodash-es'
import { usePaginatedList } from '@/composables/usePaginatedList'

export interface FailedJob {
  uuid: string
  name: string | null
  connection: string
  queue: string
  failed_at: string
  message: string
  details: string
}

const SEARCH_DELAY_MS = 300

/**
 * The failed queue jobs for the admin panel, newest first, narrowed to one
 * queue and to the jobs whose name or exception contains the search text.
 * Following pages load on demand.
 */
export function useFailedJobs() {
  const queue: Ref<string | null> = ref(null)
  const search = ref('')
  const isLoading = ref(false)
  const hasLoadError = ref(false)
  const {
    items: jobs,
    nextPageUrl,
    isFetched,
    loadFirstPage,
    loadMore
  } = usePaginatedList<FailedJob>()

  async function reload(): Promise<void> {
    const params = {
      ...(queue.value === null ? {} : { queue: queue.value }),
      ...(search.value === '' ? {} : { search: search.value })
    }

    isLoading.value = true
    hasLoadError.value = (await loadFirstPage(route('admin.failed-jobs', params))) === false
    isLoading.value = false
  }

  watch(queue, () => {
    void reload()
  })
  watch(
    search,
    debounce(() => {
      void reload()
    }, SEARCH_DELAY_MS)
  )

  onMounted(() => {
    void reload()
  })

  return {
    queue,
    search,
    jobs,
    nextPageUrl,
    isFetched,
    isLoading,
    hasLoadError,
    reload,
    loadMore
  }
}
