import { reactive, ref } from 'vue';

/**
 * Состояние формы: поля, ошибки валидации Laravel (422) и флаг отправки.
 */
export function useForm(initial) {
    const fields = reactive({ ...initial });
    const errors = ref({});
    const message = ref('');
    const submitting = ref(false);

    async function submit(action) {
        if (submitting.value) {
            return false;
        }

        submitting.value = true;
        errors.value = {};
        message.value = '';

        try {
            await action({ ...fields });
            return true;
        } catch (error) {
            const status = error.response?.status;

            if (status === 422) {
                errors.value = error.response.data.errors ?? {};
            } else if (status === 429) {
                message.value = 'Слишком много попыток. Подождите минуту и попробуйте снова.';
            } else {
                message.value = 'Не удалось выполнить запрос. Попробуйте ещё раз.';
            }

            return false;
        } finally {
            submitting.value = false;
        }
    }

    return { fields, errors, message, submitting, submit };
}
