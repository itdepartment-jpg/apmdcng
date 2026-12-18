<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import FileForm from "./Partials/FileForm.vue";

const props = defineProps({
    shipment: { type: Object, required: true },
    partners: { type: Array, default: () => [] },
    carriers: { type: Array, default: () => [] },
});

const s = props.shipment;

const form = useForm({
    pre_alert_received_at: (s.pre_alert_received_at ?? s.created_at ?? "").slice(0, 10),
    partner_id: s.partner_id ?? "",
    master_bl_number: s.master_bl_number ?? "",
    carrier_id: s.carrier_id ?? "",
    vessel_name: s.vessel_name ?? "",
    voyage_number: s.voyage_number ?? "",
    eta: s.eta ?? "",
    port_of_loading: s.port_of_loading ?? "",
    port_of_discharge: s.port_of_discharge ?? "",
    container_number: s.container_number ?? "",
    container_size: s.container_size ?? "",
});

const submit = () => form.put(route("admin.shipments.update", s.id), { preserveScroll: true });
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="`Edit ${shipment.file_number}`" />

        <div class="mx-auto max-w-4xl p-6">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-gray-900">Edit file {{ shipment.file_number }}</h1>
                <p class="text-sm text-gray-500">
                    Corrects the file details only. Move the file between stages from its workspace.
                </p>
            </div>

            <form class="rounded-xl bg-white p-6 shadow-sm" @submit.prevent="submit">
                <FileForm :form="form" :partners="partners" :carriers="carriers" />

                <div class="mt-8 flex justify-end gap-3 border-t pt-6">
                    <Link
                        :href="route('admin.shipments.show', shipment.id)"
                        class="rounded-lg border border-gray-300 px-5 py-2 text-gray-700 hover:bg-gray-50"
                    >
                        Cancel
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-[#303791] px-6 py-2 font-medium text-white hover:bg-[#252c75] disabled:opacity-50"
                    >
                        {{ form.processing ? "Saving…" : "Save changes" }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
