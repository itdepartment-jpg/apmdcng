<script setup>
import { computed, ref } from "vue";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import InputError from "@/Components/InputError.vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import {
    ArrowLeftIcon,
    CheckIcon,
    EnvelopeIcon,
    EyeIcon,
    EyeSlashIcon,
    LockClosedIcon,
    PencilIcon,
    PlusIcon,
    TrashIcon,
} from "@heroicons/vue/24/outline";
import StageBadge from "./Partials/StageBadge.vue";

const props = defineProps({
    shipment: { type: Object, required: true },
    stages: { type: Array, default: () => [] },
    next: { type: Object, default: null },
    blocker: { type: String, default: null },
    consignmentStatuses: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
});

const page = usePage();
const workflowError = computed(() => page.props.errors?.workflow);

const input = "w-full rounded-lg border-gray-300 text-sm focus:border-[#EA222F] focus:ring-[#EA222F]";

const formatDateTime = (value) =>
    value
        ? new Date(value).toLocaleString("en-GB", {
              day: "numeric",
              month: "short",
              year: "numeric",
              hour: "2-digit",
              minute: "2-digit",
          })
        : "—";

const formatDate = (value) =>
    value
        ? new Date(value).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" })
        : "—";

/* ---------- Progress ---------- */

const currentIndex = computed(() => props.stages.findIndex((s) => s.key === props.shipment.status));
const stepState = (index) =>
    props.shipment.status === "CANCELLED"
        ? "cancelled"
        : index < currentIndex.value || props.shipment.status === "COMPLETED"
          ? "done"
          : index === currentIndex.value
            ? "current"
            : "todo";

/* ---------- Next step ---------- */

const advanceForm = useForm({ rotation_number: "", note: "", location: "" });

const advance = () =>
    advanceForm.post(route("admin.shipments.advance", props.shipment.id), {
        preserveScroll: true,
        onSuccess: () => advanceForm.reset(),
    });

/* ---------- Consignees ---------- */

const emptyConsignee = () => ({
    house_bl_number: "",
    consignee_name: "",
    consignee_phone: "",
    consignee_email: "",
    description: "",
    packages: "",
    package_type: "",
    weight_kg: "",
    cbm: "",
});

const consigneeForm = useForm(emptyConsignee());
const editingId = ref(null); // null = closed, "new" = adding, id = editing

const openAdd = () => {
    consigneeForm.defaults(emptyConsignee());
    consigneeForm.reset();
    consigneeForm.clearErrors();
    closeSuggestions();
    editingId.value = "new";
};

const openEdit = (consignment) => {
    const values = Object.fromEntries(
        Object.keys(emptyConsignee()).map((key) => [key, consignment[key] ?? ""])
    );
    consigneeForm.defaults(values);
    consigneeForm.reset();
    consigneeForm.clearErrors();
    editingId.value = consignment.id;
};

/* Returning consignees: suggest names from earlier files while adding. */

const suggestions = ref([]);
const highlighted = ref(-1);
let searchTimer = null;
let searchSeq = 0;

const closeSuggestions = () => {
    clearTimeout(searchTimer);
    searchSeq++;
    suggestions.value = [];
    highlighted.value = -1;
};

const onNameInput = () => {
    if (editingId.value !== "new") return;

    const term = consigneeForm.consignee_name.trim();
    clearTimeout(searchTimer);

    if (term.length < 2) {
        closeSuggestions();
        return;
    }

    searchTimer = setTimeout(async () => {
        const seq = ++searchSeq;
        try {
            const response = await fetch(route("admin.shipments.consignees.search", { q: term }), {
                headers: { Accept: "application/json" },
            });
            if (!response.ok || seq !== searchSeq) return;
            suggestions.value = await response.json();
            highlighted.value = -1;
        } catch {
            // Suggestions are a convenience: typing still works without them.
        }
    }, 250);
};

const pickSuggestion = (suggestion) => {
    consigneeForm.consignee_name = suggestion.name;
    consigneeForm.consignee_phone = suggestion.phone ?? "";
    consigneeForm.consignee_email = suggestion.email ?? "";
    closeSuggestions();
};

const onNameKeydown = (event) => {
    if (!suggestions.value.length) return;

    if (event.key === "ArrowDown") {
        event.preventDefault();
        highlighted.value = (highlighted.value + 1) % suggestions.value.length;
    } else if (event.key === "ArrowUp") {
        event.preventDefault();
        highlighted.value = (highlighted.value - 1 + suggestions.value.length) % suggestions.value.length;
    } else if (event.key === "Enter" && highlighted.value >= 0) {
        event.preventDefault();
        pickSuggestion(suggestions.value[highlighted.value]);
    } else if (event.key === "Escape") {
        closeSuggestions();
    }
};

const saveConsignee = () => {
    const options = { preserveScroll: true, onSuccess: () => (editingId.value = null) };

    if (editingId.value === "new") {
        consigneeForm.post(route("admin.shipments.consignments.store", props.shipment.id), options);
    } else {
        consigneeForm.put(
            route("admin.shipments.consignments.update", [props.shipment.id, editingId.value]),
            options
        );
    }
};

const removeConsignee = (consignment) => {
    if (!confirm(`Remove ${consignment.consignee_name} (${consignment.house_bl_number}) from this file?`)) return;

    router.delete(route("admin.shipments.consignments.destroy", [props.shipment.id, consignment.id]), {
        preserveScroll: true,
    });
};

const nextConsignmentStatus = (consignment) =>
    ({ "IN CONTAINER": "READY FOR COLLECTION", "READY FOR COLLECTION": "DELIVERED" })[consignment.status];

const consignmentStatusLabel = (key) => props.consignmentStatuses.find((s) => s.value === key)?.label ?? key;

const setConsignmentStatus = (consignment) => {
    const status = nextConsignmentStatus(consignment);

    router.patch(
        route("admin.shipments.consignments.status", [props.shipment.id, consignment.id]),
        { status },
        { preserveScroll: true }
    );
};

const totals = computed(() =>
    props.shipment.consignments.reduce(
        (sum, c) => ({
            packages: sum.packages + (Number(c.packages) || 0),
            weight: sum.weight + (Number(c.weight_kg) || 0),
            cbm: sum.cbm + (Number(c.cbm) || 0),
        }),
        { packages: 0, weight: 0, cbm: 0 }
    )
);

/* ---------- Updates & cancel ---------- */

const updateForm = useForm({ note: "", location: "", is_public: true });

const addUpdate = () =>
    updateForm.post(route("admin.shipments.updates.store", props.shipment.id), {
        preserveScroll: true,
        onSuccess: () => updateForm.reset(),
    });

const cancelFile = () => {
    const reason = prompt(`Why is file ${props.shipment.file_number} being cancelled? Customers will see this.`);

    if (reason) {
        router.post(route("admin.shipments.cancel", props.shipment.id), { reason }, { preserveScroll: true });
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="`File ${shipment.file_number}`" />

        <div class="space-y-6 p-6">
            <!-- Header -->
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <Link
                        :href="route('admin.shipments.index')"
                        class="mb-2 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-800"
                    >
                        <ArrowLeftIcon class="h-4 w-4" /> Shipment files
                    </Link>
                    <div class="flex flex-wrap items-center gap-3">
                        <h1 class="text-2xl font-bold text-gray-900">File {{ shipment.file_number }}</h1>
                        <StageBadge :stage="shipment.status" :label="shipment.status_label" />
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="shipment.holder === 'it' ? 'bg-sky-100 text-sky-700' : 'bg-amber-100 text-amber-700'"
                        >
                            File with {{ shipment.holder_label }}
                        </span>
                        <span
                            v-if="shipment.self_service_at"
                            class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-700"
                        >
                            Live for customers
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ shipment.container_number }} · {{ shipment.container_size }} ·
                        {{ shipment.vessel_name }}<span v-if="shipment.voyage_number"> voy. {{ shipment.voyage_number }}</span>
                        · {{ shipment.partner?.name }}
                    </p>
                </div>

                <div class="flex gap-2">
                    <Link
                        v-if="can.editFile"
                        :href="route('admin.shipments.edit', shipment.id)"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                    >
                        <PencilIcon class="h-4 w-4" /> Edit details
                    </Link>
                    <button
                        v-if="can.cancel"
                        type="button"
                        class="rounded-lg border border-red-200 px-4 py-2 text-sm text-red-600 hover:bg-red-50"
                        @click="cancelFile"
                    >
                        Cancel file
                    </button>
                </div>
            </div>

            <div
                v-if="shipment.status === 'CANCELLED'"
                class="rounded-xl border border-gray-300 bg-gray-50 p-4 text-sm text-gray-700"
            >
                <strong>Cancelled.</strong> {{ shipment.cancel_reason }}
            </div>

            <!-- Progress -->
            <div class="overflow-x-auto rounded-xl bg-white p-5 shadow-sm">
                <ol class="flex min-w-max items-start">
                    <li v-for="(stage, index) in stages" :key="stage.key" class="flex items-start">
                        <div class="flex w-28 flex-col items-center text-center">
                            <div
                                class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold"
                                :class="{
                                    'bg-green-500 text-white': stepState(index) === 'done',
                                    'bg-[#EA222F] text-white ring-4 ring-red-100': stepState(index) === 'current',
                                    'bg-gray-100 text-gray-400': ['todo', 'cancelled'].includes(stepState(index)),
                                }"
                            >
                                <CheckIcon v-if="stepState(index) === 'done'" class="h-4 w-4" />
                                <span v-else>{{ index + 1 }}</span>
                            </div>
                            <p
                                class="mt-2 text-xs font-medium"
                                :class="stepState(index) === 'current' ? 'text-gray-900' : 'text-gray-500'"
                            >
                                {{ stage.label }}
                            </p>
                            <p class="text-[10px] uppercase tracking-wide text-gray-400">{{ stage.department }}</p>
                        </div>
                        <div
                            v-if="index < stages.length - 1"
                            class="mt-4 h-0.5 w-6"
                            :class="stepState(index) === 'done' ? 'bg-green-500' : 'bg-gray-200'"
                        />
                    </li>
                </ol>
            </div>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <div class="space-y-6 xl:col-span-2">
                    <!-- Next step -->
                    <div class="rounded-xl bg-white p-6 shadow-sm">
                        <h2 class="text-lg font-bold text-gray-900">Next step</h2>

                        <p v-if="workflowError" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                            {{ workflowError }}
                        </p>

                        <div v-if="!next && !blocker" class="mt-3 text-sm text-gray-500">Nothing to do.</div>

                        <div
                            v-else-if="blocker"
                            class="mt-3 flex items-start gap-3 rounded-lg bg-gray-50 p-4 text-sm text-gray-600"
                        >
                            <LockClosedIcon class="mt-0.5 h-5 w-5 flex-shrink-0 text-gray-400" />
                            <div>
                                <p v-if="next" class="font-medium text-gray-800">
                                    {{ next.label }} <span class="font-normal text-gray-400">({{ next.department }})</span>
                                </p>
                                <p>{{ blocker }}</p>
                            </div>
                        </div>

                        <form v-else class="mt-4 space-y-4" @submit.prevent="advance">
                            <p class="text-sm text-gray-600">
                                Mark this file as <strong>{{ next.label }}</strong>.
                                <span v-if="next.notifies" class="inline-flex items-center gap-1 text-[#303791]">
                                    <EnvelopeIcon class="h-4 w-4" /> Consignees with an email address will be notified.
                                </span>
                            </p>

                            <div v-if="next.requires === 'rotation_number'">
                                <label class="mb-1 block text-sm font-medium text-gray-700">Rotation number</label>
                                <input
                                    v-model="advanceForm.rotation_number"
                                    type="text"
                                    required
                                    :class="[input, 'max-w-sm font-mono uppercase']"
                                />
                                <InputError class="mt-1" :message="advanceForm.errors.rotation_number" />
                            </div>

                            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div class="md:col-span-2">
                                    <label class="mb-1 block text-sm font-medium text-gray-700">
                                        Note <span class="font-normal text-gray-400">(optional)</span>
                                    </label>
                                    <input v-model="advanceForm.note" type="text" :class="input" />
                                </div>
                                <div>
                                    <label class="mb-1 block text-sm font-medium text-gray-700">
                                        Location <span class="font-normal text-gray-400">(optional)</span>
                                    </label>
                                    <input v-model="advanceForm.location" type="text" :class="input" />
                                </div>
                            </div>

                            <button
                                type="submit"
                                :disabled="advanceForm.processing"
                                class="rounded-lg bg-[#EA222F] px-5 py-2 font-medium text-white hover:bg-[#c81b27] disabled:opacity-50"
                            >
                                {{ advanceForm.processing ? "Saving…" : `Mark: ${next.label}` }}
                            </button>
                        </form>
                    </div>

                    <!-- Consignees -->
                    <div class="rounded-xl bg-white shadow-sm">
                        <div class="flex items-center justify-between border-b p-5">
                            <div>
                                <h2 class="text-lg font-bold text-gray-900">
                                    Consignees ({{ shipment.consignments.length }})
                                </h2>
                                <p class="text-xs text-gray-500">
                                    {{ totals.packages }} packages · {{ totals.weight.toLocaleString() }} kg ·
                                    {{ totals.cbm.toFixed(3) }} cbm
                                </p>
                            </div>
                            <button
                                v-if="can.addConsignees && editingId !== 'new'"
                                type="button"
                                class="inline-flex items-center gap-2 rounded-lg bg-[#303791] px-4 py-2 text-sm font-medium text-white hover:bg-[#252c75]"
                                @click="openAdd"
                            >
                                <PlusIcon class="h-4 w-4" /> Add consignee
                            </button>
                        </div>

                        <!-- Add / edit form -->
                        <form
                            v-if="editingId !== null"
                            class="space-y-4 border-b bg-gray-50 p-5"
                            @submit.prevent="saveConsignee"
                        >
                            <h3 class="font-semibold text-gray-800">
                                {{ editingId === "new" ? "New consignee" : "Edit consignee" }}
                            </h3>
                            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">House BL number</label>
                                    <input v-model="consigneeForm.house_bl_number" type="text" :class="[input, 'uppercase']" />
                                    <InputError class="mt-1" :message="consigneeForm.errors.house_bl_number" />
                                </div>
                                <div class="relative">
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Consignee name</label>
                                    <input
                                        v-model="consigneeForm.consignee_name"
                                        type="text"
                                        autocomplete="off"
                                        role="combobox"
                                        aria-autocomplete="list"
                                        :aria-expanded="suggestions.length > 0"
                                        :placeholder="editingId === 'new' ? 'Type to find a returning consignee' : ''"
                                        :class="input"
                                        @input="onNameInput"
                                        @keydown="onNameKeydown"
                                        @blur="closeSuggestions"
                                    />
                                    <ul
                                        v-if="suggestions.length"
                                        role="listbox"
                                        class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-gray-200 bg-white py-1 text-sm shadow-lg"
                                    >
                                        <li
                                            v-for="(suggestion, index) in suggestions"
                                            :key="suggestion.name"
                                            role="option"
                                            :aria-selected="index === highlighted"
                                            class="cursor-pointer px-3 py-2"
                                            :class="index === highlighted ? 'bg-red-50' : 'hover:bg-gray-50'"
                                            @mousedown.prevent="pickSuggestion(suggestion)"
                                            @mouseenter="highlighted = index"
                                        >
                                            <p class="font-medium text-gray-800">{{ suggestion.name }}</p>
                                            <p class="text-xs text-gray-500">
                                                {{ [suggestion.phone, suggestion.email].filter(Boolean).join(" · ") || "No contact details" }}
                                            </p>
                                        </li>
                                    </ul>
                                    <InputError class="mt-1" :message="consigneeForm.errors.consignee_name" />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Phone</label>
                                    <input v-model="consigneeForm.consignee_phone" type="tel" :class="input" />
                                    <InputError class="mt-1" :message="consigneeForm.errors.consignee_phone" />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">
                                        Email <span class="text-gray-400">(for notifications)</span>
                                    </label>
                                    <input v-model="consigneeForm.consignee_email" type="email" :class="input" />
                                    <InputError class="mt-1" :message="consigneeForm.errors.consignee_email" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Cargo description</label>
                                    <input v-model="consigneeForm.description" type="text" :class="input" />
                                    <InputError class="mt-1" :message="consigneeForm.errors.description" />
                                </div>
                                <div class="grid grid-cols-2 gap-3 md:col-span-3 md:grid-cols-4">
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-600">Packages</label>
                                        <input v-model="consigneeForm.packages" type="number" min="0" :class="input" />
                                        <InputError class="mt-1" :message="consigneeForm.errors.packages" />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-600">Package type</label>
                                        <input v-model="consigneeForm.package_type" type="text" placeholder="e.g. Cartons" :class="input" />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-600">Weight (kg)</label>
                                        <input v-model="consigneeForm.weight_kg" type="number" min="0" step="0.01" :class="input" />
                                        <InputError class="mt-1" :message="consigneeForm.errors.weight_kg" />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-600">Volume (cbm)</label>
                                        <input v-model="consigneeForm.cbm" type="number" min="0" step="0.001" :class="input" />
                                        <InputError class="mt-1" :message="consigneeForm.errors.cbm" />
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button
                                    type="button"
                                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-600 hover:bg-white"
                                    @click="editingId = null"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="consigneeForm.processing"
                                    class="rounded-lg bg-[#303791] px-5 py-2 text-sm font-medium text-white hover:bg-[#252c75] disabled:opacity-50"
                                >
                                    Save consignee
                                </button>
                            </div>
                        </form>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-100 text-sm">
                                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th class="px-4 py-3">House BL</th>
                                        <th class="px-4 py-3">Consignee</th>
                                        <th class="px-4 py-3">Cargo</th>
                                        <th class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="consignment in shipment.consignments" :key="consignment.id">
                                        <td class="px-4 py-3 font-mono text-xs font-semibold">{{ consignment.house_bl_number }}</td>
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-gray-800">{{ consignment.consignee_name }}</p>
                                            <p class="text-xs text-gray-400">
                                                {{ [consignment.consignee_phone, consignment.consignee_email].filter(Boolean).join(" · ") || "No contact details" }}
                                            </p>
                                        </td>
                                        <td class="px-4 py-3 text-gray-600">
                                            <p>{{ consignment.description || "—" }}</p>
                                            <p class="text-xs text-gray-400">
                                                <span v-if="consignment.packages">{{ consignment.packages }} {{ consignment.package_type }}</span>
                                                <span v-if="consignment.weight_kg"> · {{ consignment.weight_kg }} kg</span>
                                                <span v-if="consignment.cbm"> · {{ consignment.cbm }} cbm</span>
                                            </p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span
                                                class="rounded-full px-2 py-0.5 text-xs font-medium"
                                                :class="{
                                                    'bg-gray-100 text-gray-600': consignment.status === 'IN CONTAINER',
                                                    'bg-amber-100 text-amber-700': consignment.status === 'READY FOR COLLECTION',
                                                    'bg-green-100 text-green-700': consignment.status === 'DELIVERED',
                                                }"
                                            >
                                                {{ consignment.status_label }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="flex justify-end gap-1">
                                                <button
                                                    v-if="can.updateConsignments && nextConsignmentStatus(consignment)"
                                                    type="button"
                                                    class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-green-700"
                                                    @click="setConsignmentStatus(consignment)"
                                                >
                                                    {{ consignmentStatusLabel(nextConsignmentStatus(consignment)) }}
                                                </button>
                                                <button
                                                    v-if="can.editConsignees"
                                                    type="button"
                                                    class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100"
                                                    title="Edit"
                                                    @click="openEdit(consignment)"
                                                >
                                                    <PencilIcon class="h-4 w-4" />
                                                </button>
                                                <button
                                                    v-if="can.removeConsignees"
                                                    type="button"
                                                    class="rounded-lg p-1.5 text-red-500 hover:bg-red-50"
                                                    title="Remove"
                                                    @click="removeConsignee(consignment)"
                                                >
                                                    <TrashIcon class="h-4 w-4" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!shipment.consignments.length">
                                        <td colspan="5" class="px-4 py-10 text-center text-gray-400">
                                            No consignees yet. Add each house bill of lading in this container.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Side column -->
                <div class="space-y-6">
                    <!-- Key details -->
                    <div class="rounded-xl bg-white p-6 shadow-sm">
                        <h2 class="mb-4 text-lg font-bold text-gray-900">File details</h2>
                        <dl class="space-y-3 text-sm">
                            <div v-for="[label, value] in [
                                ['Rotation number', shipment.rotation_number],
                                ['Pre-alert received', formatDate(shipment.pre_alert_received_at)],
                                ['Master BL', shipment.master_bl_number],
                                ['Carrier', shipment.carrier?.name],
                                ['Route', [shipment.port_of_loading, shipment.port_of_discharge].filter(Boolean).join(' → ')],
                                ['ETA', formatDate(shipment.eta)],
                                ['Staff tracking no.', shipment.tracking_number],
                            ]" :key="label" class="flex justify-between gap-4">
                                <dt class="text-gray-500">{{ label }}</dt>
                                <dd class="text-right font-medium text-gray-800">{{ value || "—" }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Add update -->
                    <form v-if="can.addUpdate" class="space-y-3 rounded-xl bg-white p-6 shadow-sm" @submit.prevent="addUpdate">
                        <h2 class="text-lg font-bold text-gray-900">Add an update</h2>
                        <p class="text-xs text-gray-500">For delays or notes. Does not change the stage.</p>
                        <textarea v-model="updateForm.note" rows="2" :class="input" placeholder="e.g. Vessel delayed by weather" />
                        <InputError :message="updateForm.errors.note" />
                        <input v-model="updateForm.location" type="text" :class="input" placeholder="Location (optional)" />
                        <label class="flex items-center gap-2 text-sm text-gray-600">
                            <input v-model="updateForm.is_public" type="checkbox" class="rounded border-gray-300 text-[#EA222F]" />
                            Show to customers
                        </label>
                        <button
                            type="submit"
                            :disabled="updateForm.processing"
                            class="w-full rounded-lg bg-[#303791] px-4 py-2 text-sm font-medium text-white hover:bg-[#252c75] disabled:opacity-50"
                        >
                            Add update
                        </button>
                    </form>

                    <!-- History -->
                    <div class="rounded-xl bg-white p-6 shadow-sm">
                        <h2 class="mb-4 text-lg font-bold text-gray-900">History</h2>
                        <ol class="space-y-4">
                            <li
                                v-for="event in shipment.tracking_events"
                                :key="event.id"
                                class="border-l-2 pl-4"
                                :class="event.is_public ? 'border-[#303791]' : 'border-gray-200'"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <p class="font-medium text-gray-800">
                                        {{ event.status }}
                                        <span v-if="event.consignment" class="font-mono text-xs text-gray-500">
                                            · {{ event.consignment.house_bl_number }}
                                        </span>
                                    </p>
                                    <component
                                        :is="event.is_public ? EyeIcon : EyeSlashIcon"
                                        class="h-4 w-4 flex-shrink-0"
                                        :class="event.is_public ? 'text-[#303791]' : 'text-gray-300'"
                                        :title="event.is_public ? 'Customers see this' : 'Internal only'"
                                    />
                                </div>
                                <p v-if="event.description" class="text-sm text-gray-600">{{ event.description }}</p>
                                <p v-if="event.location" class="text-xs text-gray-500">{{ event.location }}</p>
                                <p class="text-xs text-gray-400">
                                    {{ formatDateTime(event.event_date) }}
                                    <span v-if="event.user"> · {{ event.user.name }}</span>
                                    <span v-if="event.department_label"> ({{ event.department_label }})</span>
                                </p>
                                <p v-if="event.notified_at" class="inline-flex items-center gap-1 text-xs text-green-600">
                                    <EnvelopeIcon class="h-3 w-3" /> Customers emailed
                                </p>
                            </li>
                            <li v-if="!shipment.tracking_events.length" class="text-sm text-gray-400">No history yet.</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
