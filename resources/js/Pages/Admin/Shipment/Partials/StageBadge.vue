<script setup>
import { computed } from "vue";

const props = defineProps({
    stage: { type: String, default: "" },
    label: { type: String, default: "" },
});

// Colour by phase: paperwork, with IT, live for customers, finished.
const tone = computed(() => {
    if (props.stage === "CANCELLED") return "bg-gray-200 text-gray-600";
    if (props.stage === "COMPLETED") return "bg-green-100 text-green-700";
    if (["CARGO UPLOADED", "ROTATION ISSUED", "SENT TO IT"].includes(props.stage)) {
        return "bg-sky-100 text-sky-700";
    }
    if (["PRE ALERT RECEIVED", "FILED", "REGISTERED", "RETURNED TO FRONT DESK"].includes(props.stage)) {
        return "bg-amber-100 text-amber-700";
    }
    return "bg-[#303791]/10 text-[#303791]";
});
</script>

<template>
    <span :class="['inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap', tone]">
        {{ label || stage }}
    </span>
</template>
