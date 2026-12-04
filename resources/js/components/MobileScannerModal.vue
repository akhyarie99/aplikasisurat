<template>
    <div class="fixed inset-0 bg-slate-900/70 z-50 flex items-center justify-center p-3">
        <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[92vh] flex flex-col overflow-hidden shadow-2xl">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h4 class="font-semibold text-slate-900">Scan Dokumen Kamera HP (Web-to-PDF)</h4>
                    <p class="text-xs text-slate-500">Foto beberapa halaman, putar/tingkatkan kontras, lalu gabungkan jadi 1 PDF (&lt; 3 MB).</p>
                </div>
                <button @click="$emit('close')" class="text-slate-400 hover:text-slate-600 text-sm font-semibold">Tutup</button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 flex-1">
                <div class="flex flex-wrap gap-2">
                    <label class="cursor-pointer px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-2">
                        <span>📷 Ambil Foto / Kamera HP</span>
                        <input type="file" accept="image/*" capture="environment" multiple class="hidden" @change="handleFiles" />
                    </label>
                    <label class="cursor-pointer px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold inline-flex items-center gap-2">
                        <span>🖼️ Pilih Galeri</span>
                        <input type="file" accept="image/*" multiple class="hidden" @change="handleFiles" />
                    </label>
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700 ml-auto cursor-pointer">
                        <input type="checkbox" v-model="enhanceScan" class="rounded" />
                        <span>Mode Scan Kontras Tinggi</span>
                    </label>
                </div>

                <div v-if="!pages.length" class="border-2 border-dashed border-slate-300 rounded-xl p-10 text-center text-slate-400 text-sm">
                    Belum ada halaman yang diambil. Gunakan tombol kamera di atas untuk memindai halaman 1, 2, dst.
                </div>

                <div v-else class="grid sm:grid-cols-2 gap-4">
                    <div
                        v-for="(page, idx) in pages"
                        :key="page.id"
                        class="border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-2"
                    >
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-700">
                            <span>Halaman {{ idx + 1 }}</span>
                            <div class="flex gap-1.5">
                                <button @click="rotatePage(idx)" class="px-2 py-0.5 bg-white border rounded hover:bg-slate-100">↻ 90°</button>
                                <button v-if="idx > 0" @click="movePage(idx, -1)" class="px-2 py-0.5 bg-white border rounded">↑</button>
                                <button v-if="idx < pages.length - 1" @click="movePage(idx, 1)" class="px-2 py-0.5 bg-white border rounded">↓</button>
                                <button @click="removePage(idx)" class="px-2 py-0.5 bg-rose-50 text-rose-600 border border-rose-200 rounded">✕</button>
                            </div>
                        </div>
                        <img :src="page.previewUrl" class="w-full h-48 object-contain bg-white rounded border border-slate-200" />
                    </div>
                </div>
            </div>

            <div class="px-5 py-4 border-t border-slate-200 bg-slate-50 flex items-center justify-between">
                <div class="text-xs text-slate-500">
                    Total halaman: <strong>{{ pages.length }}</strong>
                    <span v-if="statusMsg" class="ml-2 text-indigo-600 font-medium">{{ statusMsg }}</span>
                </div>
                <div class="flex gap-2">
                    <button @click="$emit('close')" class="px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-200 rounded-lg">Batal</button>
                    <button
                        @click="buildPdf"
                        :disabled="!pages.length || building"
                        class="px-4 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg disabled:opacity-50"
                    >
                        {{ building ? 'Menggabungkan PDF...' : 'Gabungkan & Gunakan PDF' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { jsPDF } from 'jspdf';

const emit = defineEmits(['close', 'pdf-ready']);

const pages = ref([]);
const enhanceScan = ref(true);
const building = ref(false);
const statusMsg = ref('');

const loadImage = (file) =>
    new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = reject;
            img.src = reader.result;
        };
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });

const renderProcessedCanvas = (img, rotation = 0, enhance = true, quality = 0.78) => {
    const maxDim = 1600;
    const swap = rotation % 180 !== 0;
    let w = img.width;
    let h = img.height;
    const scale = Math.min(1, maxDim / Math.max(w, h));
    w = Math.round(w * scale);
    h = Math.round(h * scale);

    const canvas = document.createElement('canvas');
    canvas.width = swap ? h : w;
    canvas.height = swap ? w : h;

    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    ctx.save();
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((rotation * Math.PI) / 180);
    if (enhance) {
        ctx.filter = 'contrast(1.22) brightness(1.05) grayscale(0.35)';
    }
    ctx.drawImage(img, -w / 2, -h / 2, w, h);
    ctx.restore();

    return {
        dataUrl: canvas.toDataURL('image/jpeg', quality),
        width: canvas.width,
        height: canvas.height,
    };
};

const handleFiles = async (event) => {
    const files = Array.from(event.target.files || []);
    for (const file of files) {
        const img = await loadImage(file);
        const rendered = renderProcessedCanvas(img, 0, enhanceScan.value, 0.8);
        pages.value.push({
            id: crypto.randomUUID ? crypto.randomUUID() : String(Date.now() + Math.random()),
            img,
            rotation: 0,
            previewUrl: rendered.dataUrl,
        });
    }
    event.target.value = '';
};

const rotatePage = (idx) => {
    const p = pages.value[idx];
    p.rotation = (p.rotation + 90) % 360;
    p.previewUrl = renderProcessedCanvas(p.img, p.rotation, enhanceScan.value, 0.8).dataUrl;
};

const movePage = (idx, dir) => {
    const target = idx + dir;
    if (target < 0 || target >= pages.value.length) return;
    const copy = [...pages.value];
    [copy[idx], copy[target]] = [copy[target], copy[idx]];
    pages.value = copy;
};

const removePage = (idx) => {
    pages.value.splice(idx, 1);
};

const buildPdf = async () => {
    building.value = true;
    statusMsg.value = '';
    try {
        const qualities = [0.75, 0.58, 0.42];
        let finalBlob = null;

        for (const q of qualities) {
            const pdf = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4', compress: true });
            pages.value.forEach((p, idx) => {
                const { dataUrl, width, height } = renderProcessedCanvas(p.img, p.rotation, enhanceScan.value, q);
                const isLandscape = width > height;
                if (idx > 0) {
                    pdf.addPage('a4', isLandscape ? 'landscape' : 'portrait');
                }
                const pageW = pdf.internal.pageSize.getWidth();
                const pageH = pdf.internal.pageSize.getHeight();
                const ratio = Math.min((pageW - 10) / width, (pageH - 10) / height);
                const drawW = width * ratio;
                const drawH = height * ratio;
                const x = (pageW - drawW) / 2;
                const y = (pageH - drawH) / 2;
                pdf.addImage(dataUrl, 'JPEG', x, y, drawW, drawH, undefined, 'FAST');
            });
            finalBlob = pdf.output('blob');
            if (finalBlob.size <= 3 * 1024 * 1024) {
                break;
            }
        }

        const file = new File([finalBlob], `scan-surat-${Date.now()}.pdf`, { type: 'application/pdf' });
        const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
        statusMsg.value = `Ukuran PDF: ${sizeMb} MB`;
        emit('pdf-ready', { file, sizeMb });
    } finally {
        building.value = false;
    }
};
</script>
