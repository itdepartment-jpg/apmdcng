<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import FileForm from "./Partials/FileForm.vue";

defineProps({
    partners: { type: Array, default: () => [] },
    carriers: { type: Array, default: () => [] },
});

const form = useForm({
    pre_alert_received_at: new Date().toISOString().slice(0, 10),
    partner_id: "",
    master_bl_number: "",
    carrier_id: "",
    vessel_name: "",
    voyage_number: "",
    eta: "",
    port_of_loading: "",
    port_of_discharge: "",
    container_number: "",
    container_size: "",
});

const submit = () => form.post(route("admin.shipments.store"), { preserveScroll: true });
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Register Pre-Alert" />

        <div class="mx-auto max-w-4xl p-6">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-gray-900">Register Pre-Alert</h1>
                <p class="text-sm text-gray-500">
                    Opens a new shipment file at Front Desk. You will add the consignees on the next screen.
                </p>
            </div>

            <form class="rounded-xl bg-white p-6 shadow-sm" @submit.prevent="submit">
                <FileForm :form="form" :partners="partners" :carriers="carriers" />

                <div class="mt-8 flex justify-end gap-3 border-t pt-6">
                    <Link
                        :href="route('admin.shipments.index')"
                        class="rounded-lg border border-gray-300 px-5 py-2 text-gray-700 hover:bg-gray-50"
                    >
                        Cancel
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-[#EA222F] px-6 py-2 font-medium text-white hover:bg-[#c81b27] disabled:opacity-50"
                    >
                        {{ form.processing ? "Registering…" : "Register & open file" }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
