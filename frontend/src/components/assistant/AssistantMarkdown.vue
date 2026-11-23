<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { parseMarkdown, type InlineToken } from '@/lib/safeMarkdown'

/** Renders an assistant answer from the safe token tree: no v-html, internal links only. */
const props = defineProps<{ source: string }>()
const emit = defineEmits<{ navigate: [] }>()

const blocks = computed(() => parseMarkdown(props.source))

function key(token: InlineToken, i: number): string {
  return `${i}-${token.to ?? ''}-${token.bold ? 'b' : ''}`
}
</script>

<template>
  <div class="space-y-2">
    <template v-for="(block, b) in blocks" :key="b">
      <p v-if="block.kind === 'p'">
        <template v-for="(line, l) in block.lines" :key="l">
          <br v-if="l > 0" />
          <template v-for="(token, t) in line" :key="key(token, t)">
            <RouterLink
              v-if="token.to"
              :to="token.to"
              class="font-medium text-brand underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-brand"
              @click="emit('navigate')"
              >{{ token.text }}</RouterLink
            >
            <strong v-else-if="token.bold" class="font-semibold">{{ token.text }}</strong>
            <template v-else>{{ token.text }}</template>
          </template>
        </template>
      </p>
      <component
        :is="block.kind"
        v-else
        :class="block.kind === 'ul' ? 'list-disc' : 'list-decimal'"
        class="space-y-1 pl-5"
      >
        <li v-for="(item, i) in block.items" :key="i">
          <template v-for="(token, t) in item" :key="key(token, t)">
            <RouterLink
              v-if="token.to"
              :to="token.to"
              class="font-medium text-brand underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-brand"
              @click="emit('navigate')"
              >{{ token.text }}</RouterLink
            >
            <strong v-else-if="token.bold" class="font-semibold">{{ token.text }}</strong>
            <template v-else>{{ token.text }}</template>
          </template>
        </li>
      </component>
    </template>
  </div>
</template>
