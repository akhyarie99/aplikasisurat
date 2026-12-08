<template>
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-4 sm:p-5 shadow-sm min-w-0">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Kontak Eksternal & Instansi</h3>
                    <p class="text-xs text-slate-500">Nomor HP otomatis dinormalisasi ke format 628xxx dan siap disinkronkan ke WhatsApp CRM.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        v-if="auth.isSuperAdmin"
                        @click="openCategoryModal()"
                        class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition"
                    >
                        Kelola Kategori
                    </button>
                    <button
                        @click="openModal()"
                        class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold transition"
                    >
                        + Tambah Kontak
                    </button>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-2.5 sm:gap-3 mb-4">
                <input
                    v-model="search"
                    @input="resetPageAndLoad"
                    type="text"
                    placeholder="Cari nama, instansi, HP, email..."
                    class="w-full sm:flex-1 min-w-0 px-3 py-2 border border-slate-300 rounded-lg text-sm"
                />
                <select v-model="typeFilter" @change="resetPageAndLoad" class="w-full sm:w-auto px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Tipe</option>
                    <option v-for="cat in categories" :key="cat.value" :value="cat.value">{{ cat.label }}</option>
                </select>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 bg-slate-50 border-y border-slate-200">
                        <tr>
                            <th class="py-2.5 px-3">Nama / Instansi</th>
                            <th class="py-2.5 px-3">Tipe</th>
                            <th class="py-2.5 px-3">WhatsApp (628xxx)</th>
                            <th class="py-2.5 px-3">Email</th>
                            <th class="py-2.5 px-3">WA CRM ID</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="c in contacts" :key="c.id" class="hover:bg-slate-50">
                            <td class="py-3 px-3">
                                <div class="font-medium text-slate-900">{{ c.name }}</div>
                                <div class="text-xs text-slate-500">{{ c.organization || '-' }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <span class="px-2 py-0.5 rounded-full text-xs bg-slate-100 text-slate-700 whitespace-nowrap">{{ categoryLabel(c.type) }}</span>
                            </td>
                            <td class="py-3 px-3 font-mono text-xs">{{ c.phone || '-' }}</td>
                            <td class="py-3 px-3 text-xs">{{ c.email || '-' }}</td>
                            <td class="py-3 px-3 text-xs font-mono text-emerald-700">{{ c.wa_crm_contact_id || 'Belum sync' }}</td>
                            <td class="py-3 px-3 text-right space-x-2 whitespace-nowrap">
                                <button @click="openModal(c)" class="text-xs text-indigo-600 hover:underline">Edit</button>
                                <button @click="removeContact(c.id)" class="text-xs text-rose-600 hover:underline">Hapus</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="paginationMeta"
                :per-page-options="[10, 15, 25, 50]"
                @update:page="onPageChange"
                @update:per-page="onPerPageChange"
            />
        </div>

        <!-- Modal Tambah / Edit Kontak -->
        <div v-if="showModal" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 space-y-4">
                <h4 class="font-semibold text-slate-900">{{ form.id ? 'Edit Kontak' : 'Tambah Kontak Baru' }}</h4>
                <div class="space-y-3">
                    <input v-model="form.name" type="text" placeholder="Nama Kontak *" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <input v-model="form.organization" type="text" placeholder="Instansi / Perusahaan" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <input v-model="form.phone" type="text" placeholder="No. WhatsApp (cth: 08123456789)" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <input v-model="form.email" type="email" placeholder="Email" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <select v-model="form.type" class="w-full px-3 py-2 border rounded-lg text-sm bg-white">
                        <option v-for="cat in categories" :key="cat.value" :value="cat.value">{{ cat.label }}</option>
                        <option v-if="form.type && !categories.some((c) => c.value === form.type)" :value="form.type">
                            {{ form.type }}
                        </option>
                    </select>
                    <textarea v-model="form.address" rows="2" placeholder="Alamat" class="w-full px-3 py-2 border rounded-lg text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button @click="showModal = false" class="px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-lg">Batal</button>
                    <button @click="saveContact" class="px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-lg">Simpan</button>
                </div>
            </div>
        </div>

        <!-- Modal Kelola Kategori Kontak (Super Admin) -->
        <div v-if="showCategoryModal" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h4 class="font-semibold text-slate-900">Kelola Kategori Kontak</h4>
                        <p class="text-[11px] text-slate-500">Tambah, ubah, atau hapus kategori pilihan kontak.</p>
                    </div>
                    <button @click="showCategoryModal = false" class="text-xs text-slate-500 hover:text-slate-700">Tutup</button>
                </div>

                <form @submit.prevent="addCategory" class="flex flex-col sm:flex-row gap-2">
                    <input
                        v-model="newCategoryLabel"
                        type="text"
                        placeholder="Nama kategori baru (cth: Wali Murid)"
                        class="w-full sm:flex-1 min-w-0 px-3 py-2 border rounded-lg text-xs"
                    />
                    <button
                        type="submit"
                        :disabled="categoryBusy || !newCategoryLabel.trim()"
                        class="w-full sm:w-auto px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold shrink-0"
                    >
                        Tambah
                    </button>
                </form>

                <div v-if="categoryError" class="p-2.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs">
                    {{ categoryError }}
                </div>

                <ul class="divide-y divide-slate-100 text-xs max-h-64 overflow-y-auto">
                    <li v-for="cat in categories" :key="cat.value" class="py-2.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div v-if="editingCategoryValue === cat.value" class="flex-1 flex items-center gap-2 min-w-0">
                            <input
                                v-model="editingCategoryLabel"
                                type="text"
                                class="flex-1 min-w-0 px-2.5 py-1.5 border rounded-lg text-xs"
                            />
                            <button @click="saveEditCategory(cat.value)" :disabled="categoryBusy" class="px-2.5 py-1.5 bg-sky-500 text-white rounded-lg font-semibold shrink-0">Simpan</button>
                            <button @click="editingCategoryValue = null" class="px-2 py-1.5 text-slate-500 shrink-0">Batal</button>
                        </div>
                        <template v-else>
                            <div class="min-w-0">
                                <div class="font-semibold text-slate-800">{{ cat.label }}</div>
                                <div class="font-mono text-[10px] text-slate-400">{{ cat.value }}</div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <button @click="startEditCategory(cat)" class="px-2.5 py-1 text-sky-600 bg-sky-50 hover:bg-sky-100 rounded-lg font-medium">Edit</button>
                                <button @click="deleteCategory(cat)" :disabled="categoryBusy" class="px-2.5 py-1 text-rose-600 bg-rose-50 hover:bg-rose-100 rounded-lg font-medium">Hapus</button>
                            </div>
                        </template>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import PaginationBar from '@/components/PaginationBar.vue';

const auth = useAuthStore();
const contacts = ref([]);
const categories = ref([
    { value: 'government', label: 'Pemerintah' },
    { value: 'vendor', label: 'Vendor' },
    { value: 'partner', label: 'Mitra' },
    { value: 'internal', label: 'Internal' },
]);
const paginationMeta = ref(null);
const search = ref('');
const typeFilter = ref('');
const page = ref(1);
const perPage = ref(10);
const showModal = ref(false);
const form = reactive({ id: null, name: '', organization: '', phone: '', email: '', type: 'partner', address: '' });

const showCategoryModal = ref(false);
const newCategoryLabel = ref('');
const editingCategoryValue = ref(null);
const editingCategoryLabel = ref('');
const categoryBusy = ref(false);
const categoryError = ref('');

const categoryLabel = (val) => {
    const found = categories.value.find((c) => c.value === val);
    return found ? found.label : val;
};

const loadCategories = async () => {
    try {
        const { data } = await api.get('/contact-categories');
        if (Array.isArray(data.data) && data.data.length) {
            categories.value = data.data;
        }
    } catch {
        // Fallback ke default
    }
};

const loadContacts = async () => {
    const { data } = await api.get('/contacts', {
        params: { paginate: 1, page: page.value, per_page: perPage.value, search: search.value, type: typeFilter.value },
    });
    contacts.value = data.data;
    paginationMeta.value = data;
};

const resetPageAndLoad = () => {
    page.value = 1;
    loadContacts();
};

const onPageChange = (nextPage) => {
    page.value = nextPage;
    loadContacts();
};

const onPerPageChange = (nextPerPage) => {
    perPage.value = nextPerPage;
    page.value = 1;
    loadContacts();
};

const defaultContactType = () => categories.value[0]?.value || 'partner';

const openModal = (item = null) => {
    if (item) {
        Object.assign(form, item);
    } else {
        Object.assign(form, { id: null, name: '', organization: '', phone: '', email: '', type: defaultContactType(), address: '' });
    }
    showModal.value = true;
};

const saveContact = async () => {
    if (form.id) {
        await api.put(`/contacts/${form.id}`, form);
    } else {
        await api.post('/contacts', form);
    }
    showModal.value = false;
    await loadContacts();
};

const removeContact = async (id) => {
    if (!confirm('Hapus kontak ini?')) return;
    await api.delete(`/contacts/${id}`);
    await loadContacts();
};

const openCategoryModal = () => {
    categoryError.value = '';
    editingCategoryValue.value = null;
    newCategoryLabel.value = '';
    showCategoryModal.value = true;
};

const addCategory = async () => {
    const label = newCategoryLabel.value.trim();
    if (!label) return;
    categoryBusy.value = true;
    categoryError.value = '';
    try {
        const { data } = await api.post('/contact-categories', { label });
        categories.value = data.data;
        newCategoryLabel.value = '';
    } catch (e) {
        categoryError.value = e.response?.data?.message || 'Gagal menambah kategori.';
    } finally {
        categoryBusy.value = false;
    }
};

const startEditCategory = (cat) => {
    categoryError.value = '';
    editingCategoryValue.value = cat.value;
    editingCategoryLabel.value = cat.label;
};

const saveEditCategory = async (value) => {
    const label = editingCategoryLabel.value.trim();
    if (!label) return;
    categoryBusy.value = true;
    categoryError.value = '';
    try {
        const { data } = await api.put(`/contact-categories/${encodeURIComponent(value)}`, { label });
        categories.value = data.data;
        editingCategoryValue.value = null;
    } catch (e) {
        categoryError.value = e.response?.data?.message || 'Gagal memperbarui kategori.';
    } finally {
        categoryBusy.value = false;
    }
};

const deleteCategory = async (cat) => {
    if (!confirm(`Hapus kategori "${cat.label}"?`)) return;
    categoryBusy.value = true;
    categoryError.value = '';
    try {
        const { data } = await api.delete(`/contact-categories/${encodeURIComponent(cat.value)}`);
        categories.value = data.data;
        if (typeFilter.value === cat.value) {
            typeFilter.value = '';
            resetPageAndLoad();
        }
    } catch (e) {
        categoryError.value = e.response?.data?.message || 'Kategori tidak dapat dihapus.';
    } finally {
        categoryBusy.value = false;
    }
};

onMounted(async () => {
    await loadCategories();
    await loadContacts();
});
</script>
