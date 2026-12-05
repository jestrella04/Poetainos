<script setup lang="ts">
import { computed, ref, type Ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import PoLayoutAdmin from '../layouts/PoLayoutAdmin.vue'
import PoAdminTitle from './partials/PoAdminTitle.vue'
import { useFailedJobs, type FailedJob } from '@/composables/useFailedJobs'
import { useDates } from '@/composables/useDates'
import { useRequestFailure } from '@/composables/useRequestFailure'
import { useTypeGuards } from '@/composables/useTypeGuards'
import type { InertiaPageProps } from '@/types/inertia'

defineOptions({
  layout: PoLayoutAdmin
})

type ActionMethod = 'post' | 'delete'

interface ConfirmableAction {
  method: ActionMethod
  url: string
  message: string
  label: string
  color: string
}

const ALL_QUEUES = 'all'

const { t } = useI18n()
const { relativeDate, toLocaleDateTime } = useDates()
const { isBlank } = useTypeGuards()
const page = usePage<InertiaPageProps<{ queues: string[] }>>()
const { queue, search, jobs, nextPageUrl, isFetched, isLoading, hasLoadError, reload, loadMore } =
  useFailedJobs()
// Vuetify selects can't tell a null value from no selection, so "all queues" has a value of its own
const queueFilter = computed({
  get: () => queue.value ?? ALL_QUEUES,
  set: (value: string) => {
    queue.value = value === ALL_QUEUES ? null : value
  }
})
const queueOptions = computed(() => [
  { title: t('main.all'), value: ALL_QUEUES },
  ...page.props.queues.map((name) => ({ title: name, value: name }))
])
const hasJobs = computed(() => jobs.value.length > 0)
const isEmpty = computed(
  () => isFetched.value && hasJobs.value === false && isLoading.value === false
)
const queueParams = computed(() => (queue.value === null ? {} : { queue: queue.value }))

const pendingAction: Ref<ConfirmableAction | null> = ref(null)
const isConfirming = computed({
  get: () => pendingAction.value !== null,
  set: (isOpen: boolean) => {
    if (isOpen === false) {
      pendingAction.value = null
    }
  }
})
const actionForm = useForm({})
const { onHttpException, onNetworkError } = useRequestFailure()

function jobName(job: FailedJob): string {
  return job.name ?? t('admin.unknown-job')
}

// The server answers with a redirect back and a flash message; the list is then fetched again
function submit(method: ActionMethod, url: string): void {
  actionForm.submit(method, url, {
    preserveScroll: true,
    preserveState: true,
    onHttpException,
    onNetworkError,
    onSuccess: () => {
      pendingAction.value = null
      void reload()
    }
  })
}

function retry(job: FailedJob): void {
  submit('post', route('admin.failed-jobs.retry', job.uuid))
}

function confirmDelete(job: FailedJob): void {
  pendingAction.value = {
    method: 'delete',
    url: route('admin.failed-jobs.destroy', job.uuid),
    message: `${t('admin.delete-failed-job-confirm', { job: jobName(job) })} ${t('main.action-irreversible')}`,
    label: t('main.delete'),
    color: 'error'
  }
}

function confirmRetryAll(): void {
  pendingAction.value = {
    method: 'post',
    url: route('admin.failed-jobs.retry-all', queueParams.value),
    message:
      queue.value === null
        ? t('admin.retry-all-confirm')
        : t('admin.retry-queue-confirm', { queue: queue.value }),
    label: t('admin.retry-all'),
    color: 'primary'
  }
}

function confirmDeleteAll(): void {
  pendingAction.value = {
    method: 'delete',
    url: route('admin.failed-jobs.destroy-all', queueParams.value),
    message: `${
      queue.value === null
        ? t('admin.delete-all-confirm')
        : t('admin.delete-queue-confirm', { queue: queue.value })
    } ${t('main.action-irreversible')}`,
    label: t('admin.delete-all'),
    color: 'error'
  }
}

function submitPendingAction(): void {
  if (pendingAction.value !== null) {
    submit(pendingAction.value.method, pendingAction.value.url)
  }
}
</script>

<template>
  <po-wrapper>
    <po-admin-title :title="$t('admin.failed-jobs')" />

    <v-row density="compact" align="center" class="mb-4">
      <v-col cols="12" md="3">
        <v-select
          v-model="queueFilter"
          :items="queueOptions"
          :label="$t('admin.queue')"
          prepend-inner-icon="fas fa-list"
          hide-details
        />
      </v-col>
      <v-col cols="12" md="5">
        <v-text-field
          :model-value="search"
          :label="$t('admin.search-failed-jobs')"
          prepend-inner-icon="fas fa-magnifying-glass"
          clearable
          hide-details
          @update:model-value="search = $event ?? ''"
        />
      </v-col>
      <v-col cols="12" md="4" class="d-flex justify-end ga-2">
        <po-button
          color="secondary"
          size="small"
          icon
          :title="$t('main.reload')"
          :disabled="isLoading"
          @click="reload"
        >
          <v-icon icon="fas fa-rotate-right" />
        </po-button>
        <po-button
          color="primary"
          size="small"
          icon
          :title="$t('admin.retry-all')"
          :disabled="hasJobs === false || actionForm.processing"
          @click="confirmRetryAll"
        >
          <v-icon icon="fas fa-arrows-rotate" />
        </po-button>
        <po-button
          color="error"
          size="small"
          icon
          :title="$t('admin.delete-all')"
          :disabled="hasJobs === false || actionForm.processing"
          @click="confirmDeleteAll"
        >
          <v-icon icon="fas fa-trash" />
        </po-button>
      </v-col>
    </v-row>

    <v-skeleton-loader v-if="isFetched === false" type="list-item-two-line@5" />

    <v-alert
      v-else-if="hasLoadError"
      type="error"
      variant="tonal"
      :text="$t('main.error-try-again')"
    />

    <v-alert v-else-if="isEmpty" type="info" variant="tonal" :text="$t('admin.no-failed-jobs')" />

    <template v-else>
      <v-expansion-panels variant="accordion" multiple>
        <v-expansion-panel v-for="job in jobs" :key="job.uuid">
          <v-expansion-panel-title>
            <div class="d-flex align-center ga-3 w-100 overflow-hidden">
              <v-chip size="x-small" label class="flex-shrink-0">{{ job.queue }}</v-chip>
              <span
                class="text-caption text-medium-emphasis flex-shrink-0"
                :title="toLocaleDateTime(job.failed_at)"
              >
                {{ relativeDate(job.failed_at) }}
              </span>
              <span class="text-body-2 font-weight-bold flex-shrink-0">{{ jobName(job) }}</span>
              <span class="text-body-2 text-truncate">{{ job.message }}</span>
            </div>
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-2">
              <span class="text-caption text-medium-emphasis">
                {{ toLocaleDateTime(job.failed_at) }} · {{ job.connection }} · {{ job.uuid }}
              </span>
              <div class="d-flex ga-2">
                <po-button
                  color="primary"
                  size="small"
                  prepend-icon="fas fa-rotate-right"
                  :disabled="actionForm.processing"
                  @click="retry(job)"
                >
                  {{ $t('admin.retry') }}
                </po-button>
                <po-button
                  color="error"
                  size="small"
                  prepend-icon="fas fa-trash"
                  :disabled="actionForm.processing"
                  @click="confirmDelete(job)"
                >
                  {{ $t('main.delete') }}
                </po-button>
              </div>
            </div>
            <pre class="text-caption overflow-x-auto bg-surface-variant rounded pa-3">{{
              job.details === '' ? job.message : `${job.message}\n${job.details}`
            }}</pre>
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>

      <po-infinite-scroll v-if="isBlank(nextPageUrl) === false" @load="loadMore" />
    </template>

    <v-dialog v-model="isConfirming" width="500">
      <v-card v-if="pendingAction !== null" :title="$t('main.proceed-with-caution')">
        <po-modal-close @click.prevent="isConfirming = false" />
        <v-card-text>
          <p class="mb-2">{{ pendingAction.message }}</p>

          <v-divider class="mt-3" />

          <po-button
            :color="pendingAction.color"
            block
            :disabled="actionForm.processing"
            @click="submitPendingAction"
          >
            <span v-if="!actionForm.processing">{{ pendingAction.label }}</span>
            <v-progress-circular v-else indeterminate />
          </po-button>
        </v-card-text>
      </v-card>
    </v-dialog>
  </po-wrapper>
</template>
