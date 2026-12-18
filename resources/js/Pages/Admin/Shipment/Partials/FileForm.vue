<script setup>
import InputError from "@/Components/InputError.vue";

defineProps({
    form: { type: Object, required: true },
    partners: { type: Array, default: () => [] },
    carriers: { type: Array, default: () => [] },
});

const input = "w-full rounded-lg border-gray-300 text-sm focus:border-[#EA222F] focus:ring-[#EA222F]";
const label = "mb-1 block text-sm font-medium text-gray-700";
</script>

<template>
    <div class="space-y-8">
        <!-- Pre-alert -->
        <section>
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wider text-gray-400">Pre-alert</h2>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <div>
                    <label :class="label">Date received</label>
                    <input v-model="form.pre_alert_received_at" type="date" :class="input" />
                    <InputError class="mt-1" :message="form.errors.pre_alert_received_at" />
                </div>

                <div>
                    <label :class="label">From (overseas partner)</label>
                    <select v-model="form.partner_id" :class="input">
                        <option value="">Select partner</option>
                        <option v-for="partner in partners" :key="partner.id" :value="partner.id">
                            {{ partner.name }}
                        </option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.partner_id" />
                </div>

                <div>
                    <label :class="label">Master BL number <span class="font-normal text-gray-400">(optional)</span></label>
                    <input v-model="form.master_bl_number" type="text" :class="input" placeholder="e.g. HLCUANR2512345" />
                    <InputError class="mt-1" :message="form.errors.master_bl_number" />
                </div>
            </div>
        </section>

        <!-- Vessel -->
        <section>
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wider text-gray-400">Vessel & route</h2>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <div>
                    <label :class="label">Carrier</label>
                    <select v-model="form.carrier_id" :class="input">
                        <option value="">Select carrier</option>
                        <option v-for="carrier in carriers" :key="carrier.id" :value="carrier.id">
                            {{ carrier.name }}
                        </option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.carrier_id" />
                </div>

                <div>
                    <label :class="label">Vessel name</label>
                    <input v-model="form.vessel_name" type="text" :class="input" />
                    <InputError class="mt-1" :message="form.errors.vessel_name" />
                </div>

                <div>
                    <label :class="label">Voyage number <span class="font-normal text-gray-400">(optional)</span></label>
                    <input v-model="form.voyage_number" type="text" :class="input" />
                    <InputError class="mt-1" :message="form.errors.voyage_number" />
                </div>

                <div>
                    <label :class="label">ETA <span class="font-normal text-gray-400">(optional)</span></label>
                    <input v-model="form.eta" type="date" :class="input" />
                    <InputError class="mt-1" :message="form.errors.eta" />
                </div>

                <div>
                    <label :class="label">Port of loading <span class="font-normal text-gray-400">(optional)</span></label>
                    <input v-model="form.port_of_loading" type="text" :class="input" placeholder="e.g. Antwerp" />
                    <InputError class="mt-1" :message="form.errors.port_of_loading" />
                </div>

                <div>
                    <label :class="label">Port of discharge <span class="font-normal text-gray-400">(optional)</span></label>
                    <input v-model="form.port_of_discharge" type="text" :class="input" placeholder="e.g. Apapa, Lagos" />
                    <InputError class="mt-1" :message="form.errors.port_of_discharge" />
                </div>
            </div>
        </section>

        <!-- Container -->
        <section>
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wider text-gray-400">Container</h2>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <div>
                    <label :class="label">Container number</label>
                    <input v-model="form.container_number" type="text" :class="input" placeholder="e.g. MSCU1234567" />
                    <InputError class="mt-1" :message="form.errors.container_number" />
                </div>

                <div>
                    <label :class="label">Container size</label>
                    <select v-model="form.container_size" :class="input">
                        <option value="">Select size</option>
                        <option v-for="size in ['20FT', '40FT', '40FT HC', '45FT']" :key="size" :value="size">
                            {{ size }}
                        </option>
                        <option
                            v-if="form.container_size && !['20FT', '40FT', '40FT HC', '45FT'].includes(form.container_size)"
                            :value="form.container_size"
                        >
                            {{ form.container_size }}
                        </option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.container_size" />
                </div>
            </div>
        </section>
    </div>
</template>
