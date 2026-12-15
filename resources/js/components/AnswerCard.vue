<script setup>
import { computed, ref } from 'vue';

const props = defineProps({ item: Object });
const active = ref(null);

const meta = computed(() => {
    const parts = [];
    if (props.item.mode === 'claude' && props.item.model) parts.push(props.item.model);
    if (props.item.mode === 'extractive') parts.push('passages only (no API key)');
    if (props.item.usage.input_tokens != null) {
        parts.push(`${props.item.usage.input_tokens + props.item.usage.output_tokens} tokens`);
    }
    parts.push(`${(props.item.duration_ms / 1000).toFixed(1)} s`);
    return parts.join(' · ');
});
</script>

<template>
    <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h3 class="font-medium">{{ item.question }}</h3>

        <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-800">
            <template v-for="(segment, i) in item.answer" :key="i">
                <span>{{ segment.text }}</span>
                <button
                    v-for="n in segment.citations"
                    :key="n"
                    type="button"
                    class="mx-0.5 align-super text-[0.7rem] font-semibold text-indigo-600 hover:underline"
                    :aria-label="`Show source ${n}`"
                    @click="active = active === n ? null : n"
                >[{{ n }}]</button>
            </template>
        </p>

        <ol v-if="item.sources.length" class="mt-4 space-y-2 border-t border-slate-100 pt-4">
            <li
                v-for="source in item.sources"
                :key="source.number"
                class="rounded-lg px-3 py-2 text-sm transition-colors"
                :class="active === source.number ? 'bg-indigo-50 ring-1 ring-indigo-200' : 'bg-slate-50'"
            >
                <p class="text-xs font-medium text-slate-600">
                    [{{ source.number }}] {{ source.document_title }} · passage {{ source.position + 1 }}
                </p>
                <blockquote class="mt-1 text-slate-700">“{{ source.quote }}”</blockquote>
            </li>
        </ol>

        <p class="mt-4 text-xs text-slate-400">{{ meta }}</p>
    </article>
</template>
