<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    autocomplete: {
        type: String,
        default: 'current-password',
    },
    error: {
        type: String,
        default: '',
    },
    autofocus: {
        type: Boolean,
        default: false,
    },
});

const model = defineModel({
    type: String,
    required: true,
});

const isVisible = ref(false);
const errorId = computed(() => `${props.id}-error`);
</script>

<template>
    <div>
        <label :for="id" class="auth-label block text-sm font-medium text-slate-800">
            {{ label }}
        </label>

        <div class="relative mt-1">
            <input
                :id="id"
                v-model="model"
                :type="isVisible ? 'text' : 'password'"
                :name="id"
                :autocomplete="autocomplete"
                :autofocus="autofocus"
                :aria-invalid="Boolean(error)"
                :aria-describedby="error ? errorId : undefined"
                class="auth-input auth-password-input block w-full"
                required
            />
            <button
                type="button"
                class="absolute right-0 top-0 flex h-11 w-11 items-center justify-center rounded-md text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#087A43] focus-visible:ring-offset-1"
                :aria-label="isVisible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                :aria-pressed="isVisible"
                @click="isVisible = !isVisible"
            >
                <svg
                    v-if="!isVisible"
                    aria-hidden="true"
                    class="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
                <svg
                    v-else
                    aria-hidden="true"
                    class="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M9.88 9.88A3 3 0 0 0 14.12 14.12" />
                    <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                    <path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                    <path d="m2 2 20 20" />
                </svg>
            </button>
        </div>

        <p
            v-if="error"
            :id="errorId"
            role="alert"
            class="mt-1.5 text-sm text-red-700"
        >
            {{ error }}
        </p>
    </div>
</template>
