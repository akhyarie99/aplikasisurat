<template>
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Kontak Eksternal & Instansi</h3>
                    <p class="text-xs text-slate-500">Nomor HP otomatis dinormalisasi ke format 628xxx dan siap disinkronkan ke WhatsApp CRM.</p>
                </div>
                <button
                    @click="openModal()"
                    class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold transition"
                >
                    + Tambah Kontak
                </button>
            </div>

            <div class="flex flex-wrap gap-3 mb-4">
                <input
                    v-model="search"
                    @input="resetPageAndLoad"
                    type="text"
                    placeholder="Cari nama, instansi, HP, email..."
                    class="flex-1 min-w-[220px] px-3 py-2 border border-slate-300 rounded-lg text-sm"
                />
                <select v-model="typeFilter" @change="resetPageAndLoad" class="px-3 py-2 border border-slate-300 rounded-lg text-sm">
                    <option value="">Semua Tipe</option>
                    <option value="government">Pemerintah</option>
                    <option value="vendor">Vendor</option>
                    <option value="partner">Mitra</option>
                    <option value="internal">Internal</option>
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
                                <span class="px-2 py-0.5 rounded-full text-xs bg-slate-100 text-slate-700">{{ c.type }}</span>
                            </td>
                            <td class="py-3 px-3 font-mono text-xs">{{ c.phone || '-' }}</td>
                            <td class="py-3 px-3 text-xs">{{ c.email || '-' }}</td>
                            <td class="py-3 px-3 text-xs font-mono text-emerald-700">{{ c.wa_crm_contact_id || 'Belum sync' }}</td>
                            <td class="py-3 px-3 text-right space-x-2">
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

        <div v-if="showModal" class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-xl max-w-md w-full p-6 space-y-4">
                <h4 class="font-semibold text-slate-900">{{ form.id ? 'Edit Kontak' : 'Tambah Kontak Baru' }}</h4>
                <div class="space-y-3">
                    <input v-model="form.name" type="text" placeholder="Nama Kontak *" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <input v-model="form.organization" type="text" placeholder="Instansi / Perusahaan" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <input v-model="form.phone" type="text" placeholder="No. WhatsApp (cth: 08123456789)" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <input v-model="form.email" type="email" placeholder="Email" class="w-full px-3 py-2 border rounded-lg text-sm" />
                    <select v-model="form.type" class="w-full px-3 py-2 border rounded-lg text-sm">
                        <option value="government">Pemerintah</option>
                        <option value="vendor">Vendor</option>
                        <option value="partner">Mitra</option>
                        <option value="internal">Internal</option>
                    </select>
                    <textarea v-model="form.address" rows="2" placeholder="Alamat" class="w-full px-3 py-2 border rounded-lg text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button @click="showModal = false" class="px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-lg">Batal</button>
                    <button @click="saveContact" class="px-4 py-2 text-xs font-semibold bg-indigo-600 text-white rounded-lg">Simpan</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import PaginationBar from '@/components/PaginationBar.vue';

const contacts = ref([]);
const paginationMeta = ref(null);
const search = ref('');
const typeFilter = ref('');
const page = ref(1);
const perPage = ref(10);
const showModal = ref(false);
const form = reactive({ id: null, name: '', organization: '', phone: '', email: '', type: 'partner', address: '' });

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

const openModal = (item = null) => {
    if (item) {
        Object.assign(form, item);
    } else {
        Object.assign(form, { id: null, name: '', organization: '', phone: '', email: '', type: 'partner', address: '' });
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

onMounted(loadContacts);
</script>
