<script setup>
import { ref } from 'vue';
import { api, errorMessage } from '../api';
import AnswerCard from './AnswerCard.vue';

const props = defineProps({ ready: Boolean, selected: Array, documents: Array, questions: Array });
const emit = defineEmits(['asked']);

const question = ref('');
const asking = ref(false);
const error = ref('');

async function ask() {
    if (question.value.trim().length < 3 || asking.value) return;
    error.value = '';
    asking.value = true;
    try {
        emit('asked', await api.ask(question.value.trim(), props.selected));
        question.value = '';
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        asking.value = false;
    }
}
</script>

<template>
    <section class="space-y-6">
        <form class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="ask">
            <label for="question" class="font-medium">Ask a question</label>
            <textarea
                id="question"
                v-model="question"
                rows="3"
                maxlength="1000"
                class="mt-3 w-full resize-y rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                :placeholder="ready ? 'e.g. How much is the home office budget?' : 'Upload a document first'"
                :disabled="!ready"
                @keydown.enter.exact.prevent="ask"
            />
            <div class="mt-3 flex items-center justify-between gap-4">
                <p class="text-xs text-slate-500">
                    {{ selected.length ? `Searching ${selected.length} selected document(s)` : 'Searching all documents' }}
                </p>
                <button
                    type="submit"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                    :disabled="!ready || asking || question.trim().length < 3"
                >
                    {{ asking ? 'Thinking…' : 'Ask' }}
                </button>
            </div>
            <p v-if="error" class="mt-3 text-sm text-red-700">{{ error }}</p>
        </form>

        <AnswerCard v-for="q in questions" :key="q.id" :item="q" />
    </section>
</template>
