import axios from './bootstrap';

/** Turns an Axios error into a sentence a person can act on. */
export function errorMessage(error) {
    const data = error?.response?.data;
    if (data?.errors) {
        return Object.values(data.errors).flat()[0];
    }
    if (error?.response?.status === 429) {
        return 'You are asking too fast. Wait a minute and try again.';
    }
    return data?.message || 'Something went wrong. Please try again.';
}

export const api = {
    documents: () => axios.get('/api/documents').then((r) => r.data.data),
    upload: (file) => {
        const form = new FormData();
        form.append('file', file);
        return axios.post('/api/documents', form).then((r) => r.data.data);
    },
    remove: (id) => axios.delete(`/api/documents/${id}`),
    questions: () => axios.get('/api/questions').then((r) => r.data.data),
    ask: (question, documentIds) =>
        axios.post('/api/questions', { question, document_ids: documentIds }).then((r) => r.data.data),
};
