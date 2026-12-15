<script setup>
import { onMounted, ref } from 'vue';
import { api, errorMessage } from '../api';
import DocumentsPanel from './DocumentsPanel.vue';
import AskPanel from './AskPanel.vue';

const documents = ref([]);
const selected = ref([]);
const questions = ref([]);
const loadError = ref('');

async function loadDocuments() {
    documents.value = await api.documents();
    const ids = documents.value.map((d) => d.id);
    selected.value = selected.value.filter((id) => ids.includes(id));
}

onMounted(async () => {
    try {
        await loadDocuments();
        questions.value = await api.questions();
    } catch (error) {
        loadError.value = errorMessage(error);
    }
});
</script>

<template>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <header class="mb-8">
            <h1 class="text-2xl font-semibold tracking-tight">Ask My Docs</h1>
            <p class="mt-1 text-slate-600">
                Upload documents, ask questions, and get answers that cite the exact passages they came from.
            </p>
        </header>

        <p v-if="loadError" class="mb-6 rounded-md bg-red-50 px-4 py-3 text-sm text-red-700">{{ loadError }}</p>

        <div class="grid gap-6 lg:grid-cols-[22rem_1fr]">
            <DocumentsPanel v-model:selected="selected" :documents="documents" @changed="loadDocuments" />
            <AskPanel
                :ready="documents.some((d) => d.status === 'ready')"
                :selected="selected"
                :documents="documents"
                :questions="questions"
                @asked="(q) => questions.unshift(q)"
            />
        </div>
    </div>
</template>
