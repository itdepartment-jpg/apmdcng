<script setup>
import { computed, reactive, watch } from "vue";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, router } from "@inertiajs/vue3";
import {
    ArrowPathIcon,
    ComputerDesktopIcon,
    FolderOpenIcon,
    GlobeAltIcon,
    InboxStackIcon,
    MagnifyingGlassIcon,
    PencilIcon,
    PlusIcon,
    TrashIcon,
} from "@heroicons/vue/24/outline";
import StageBadge from "./Partials/StageBadge.vue";

const props = defineProps({
    shipments: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    statuses: { type: Array, default: () => [] },
    partners: { type: Array, default: () => [] },
    carriers: { type: Array, default: () => [] },
    myDesks: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
});

const filters = reactive({
    desk: props.filters?.desk ?? "all",
    search: props.filters?.search ?? "",
    status: props.filters?.status ?? "",
    partner_id: props.filters?.partner_id ? String(props.filters.partner_id) : "",
    carrier_id: props.filters?.carrier_id ? String(props.filters.carrier_id) : "",
    eta_from: props.filters?.eta_from ?? "",
    eta_to: props.filters?.eta_to ?? "",
});

const deskLabel = computed(() =>
    props.myDesks.length > 1
        ? "Front Desk & IT"
        : props.myDesks[0] === "it"
          ? "IT"
          : "Front Desk"
);

const applyFilters = () => {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== "" && value !== null)
    );

    router.get(route("admin.shipments.index"), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

let searchTimeout = null;

watch(
    () => filters.search,
    () => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(applyFilters, 400);
    }
);

const setDesk = (desk) => {
    filters.desk = desk;
    applyFilters();
};

const clearFilters = () => {
    Object.assign(filters, {
        search: "",
        status: "",
        partner_id: "",
        carrier_id: "",
        eta_from: "",
        eta_to: "",
    });
    applyFilters();
};

const deleteShipment = (shipment) => {
    if (!confirm(`Delete file ${shipment.file_number}? This also deletes its consignees and history.`)) {
        return;
    }

    router.delete(route("admin.shipments.destroy", shipment.id), { preserveScroll: true });
};

const formatDate = (date) =>
    date
        ? new Date(date).toLocaleDateString("en-GB", {
              day: "numeric",
              month: "short",
              year: "numeric",
          })
        : "—";

const cards = computed(() => [
    { label: "All files", value: props.stats.total ?? 0, icon: FolderOpenIcon, tone: "bg-[#303791]/10 text-[#303791]" },
    { label: "With Front Desk", value: props.stats.with_front_desk ?? 0, icon: InboxStackIcon, tone: "bg-amber-100 text-amber-700" },
    { label: "With IT", value: props.stats.with_it ?? 0, icon: ComputerDesktopIcon, tone: "bg-sky-100 text-sky-700" },
    { label: "Live for customers", value: props.stats.self_service ?? 0, icon: GlobeAltIcon, tone: "bg-green-100 text-green-700" },
]);
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Shipment Files" />

        <div class="p-6 space-y-6">
            <!-- Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Shipment Files</h1>
                    <p class="text-sm text-gray-500">
                        Pre-alert → Front Desk → IT → Front Desk → customer self-service.
                    </p>
                </div>

                <Link
                    v-if="can.register"
                    :href="route('admin.shipments.create')"
                    class="inline-flex items-center gap-2 rounded-lg bg-[#EA222F] px-4 py-2 font-medium text-white hover:bg-[#c81b27]"
                >
                    <PlusIcon class="h-5 w-5" />
                    Register Pre-Alert
                </Link>
            </div>

            <!-- Summary -->
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div
                    v-for="card in cards"
                    :key="card.label"
                    class="flex items-center gap-4 rounded-xl bg-white p-5 shadow-sm"
                >
                    <div :class="['rounded-lg p-3', card.tone]">
                        <component :is="card.icon" class="h-6 w-6" />
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">{{ card.label }}</p>
                        <p class="text-2xl font-bold text-gray-900">{{ card.value }}</p>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white shadow-sm">
                <!-- Desk tabs -->
                <div v-if="myDesks.length" class="flex gap-1 border-b px-4 pt-3">
                    <button
                        v-for="tab in [
                            { key: 'mine', label: `With ${deskLabel}` },
                            { key: 'all', label: 'All files' },
                        ]"
                        :key="tab.key"
                        type="button"
                        class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-sm font-medium"
                        :class="
                            filters.desk === tab.key
                                ? 'border-[#EA222F] text-[#EA222F]'
                                : 'border-transparent text-gray-500 hover:text-gray-800'
                        "
                        @click="setDesk(tab.key)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Filters -->
                <div class="grid grid-cols-1 gap-3 p-4 md:grid-cols-3 lg:grid-cols-6">
                    <div class="relative md:col-span-3 lg:col-span-2">
                        <MagnifyingGlassIcon class="absolute left-3 top-2.5 h-5 w-5 text-gray-400" />
                        <input
                            v-model="filters.search"
                            type="search"
                            placeholder="File, container, BL, rotation no., consignee…"
                            class="w-full rounded-lg border-gray-300 pl-10 text-sm"
                        />
                    </div>

                    <select v-model="filters.status" class="rounded-lg border-gray-300 text-sm" @change="applyFilters">
                        <option value="">All stages</option>
                        <option v-for="status in statuses" :key="status.value" :value="status.value">
                            {{ status.label }}
                        </option>
                    </select>

                    <select v-model="filters.partner_id" class="rounded-lg border-gray-300 text-sm" @change="applyFilters">
                        <option value="">All partners</option>
                        <option v-for="partner in partners" :key="partner.id" :value="String(partner.id)">
                            {{ partner.name }}
                        </option>
                    </select>

                    <select v-model="filters.carrier_id" class="rounded-lg border-gray-300 text-sm" @change="applyFilters">
                        <option value="">All carriers</option>
                        <option v-for="carrier in carriers" :key="carrier.id" :value="String(carrier.id)">
                            {{ carrier.name }}
                        </option>
                    </select>

                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50"
                        @click="clearFilters"
                    >
                        <ArrowPathIcon class="h-4 w-4" />
                        Clear
                    </button>
                </div>

                <!-- Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">File</th>
                                <th class="px-4 py-3">Container</th>
                                <th class="px-4 py-3">Vessel</th>
                                <th class="px-4 py-3 text-center">Consignees</th>
                                <th class="px-4 py-3">Stage</th>
                                <th class="px-4 py-3">File with</th>
                                <th class="px-4 py-3">Rotation no.</th>
                                <th class="px-4 py-3">ETA</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="shipment in shipments.data" :key="shipment.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <Link
                                        :href="route('admin.shipments.show', shipment.id)"
                                        class="font-semibold text-[#303791] hover:underline"
                                    >
                                        {{ shipment.file_number }}
                                    </Link>
                                    <p class="text-xs text-gray-400">{{ shipment.partner?.name }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-gray-800">{{ shipment.container_number }}</p>
                                    <p class="text-xs text-gray-400">{{ shipment.container_size }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="text-gray-800">{{ shipment.vessel_name }}</p>
                                    <p v-if="shipment.voyage_number" class="text-xs text-gray-400">
                                        Voy. {{ shipment.voyage_number }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-center">{{ shipment.consignments_count }}</td>
                                <td class="px-4 py-3">
                                    <StageBadge :stage="shipment.status" :label="shipment.status_label" />
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            shipment.holder === 'it'
                                                ? 'bg-sky-100 text-sky-700'
                                                : 'bg-amber-100 text-amber-700'
                                        "
                                    >
                                        {{ shipment.holder_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">{{ shipment.rotation_number || "—" }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ formatDate(shipment.eta) }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-2">
                                        <Link
                                            :href="route('admin.shipments.show', shipment.id)"
                                            class="rounded-lg bg-[#303791] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#252c75]"
                                        >
                                            Open
                                        </Link>
                                        <Link
                                            v-if="can.register"
                                            :href="route('admin.shipments.edit', shipment.id)"
                                            class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100"
                                            title="Edit file details"
                                        >
                                            <PencilIcon class="h-4 w-4" />
                                        </Link>
                                        <button
                                            v-if="can.delete"
                                            type="button"
                                            class="rounded-lg p-1.5 text-red-500 hover:bg-red-50"
                                            title="Delete file"
                                            @click="deleteShipment(shipment)"
                                        >
                                            <TrashIcon class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!shipments.data.length">
                                <td colspan="9" class="px-4 py-12 text-center text-gray-400">
                                    {{ filters.desk === "mine" ? "No files are with your desk right now." : "No shipment files found." }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div
                    v-if="shipments.last_page > 1"
                    class="flex flex-col items-center justify-between gap-3 border-t px-4 py-3 text-sm text-gray-500 sm:flex-row"
                >
                    <span>Showing {{ shipments.from }}–{{ shipments.to }} of {{ shipments.total }}</span>
                    <div class="flex flex-wrap gap-1">
                        <template v-for="(link, index) in shipments.links" :key="index">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                preserve-scroll
                                class="min-w-9 rounded-lg px-3 py-1.5 text-center"
                                :class="link.active ? 'bg-[#303791] text-white' : 'hover:bg-gray-100'"
                                v-html="link.label"
                            />
                            <span v-else class="min-w-9 px-3 py-1.5 text-center text-gray-300" v-html="link.label" />
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
