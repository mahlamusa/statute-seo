/**
 * Tests for running a paid AI action that waited behind the save prompt.
 *
 * @since 1.0.0
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { runHeldAction } from '@/js/cloud/runHeldAction'

vi.mock('@/js/cloud/cloudContext', () => ({ refreshCloudContext: vi.fn() }))
vi.mock('@/js/cloud/handleCloudError', () => ({ handleCloudError: vi.fn() }))

describe('runHeldAction', () => {
    beforeEach(() => {
        vi.clearAllMocks()
    })

    it('runs the action and refreshes the balance', async () => {
        const run = vi.fn(async () => {})
        const onError = vi.fn()

        await runHeldAction(run, onError)

        expect(run).toHaveBeenCalledTimes(1)
        expect(refreshCloudContext).toHaveBeenCalledWith(true)
        expect(onError).not.toHaveBeenCalled()
    })

    it('leaves a cloud error to its dialog', async () => {
        const err = new Error('no credits')
        handleCloudError.mockReturnValue(true)
        const onError = vi.fn()

        await runHeldAction(async () => {
            throw err
        }, onError)

        expect(handleCloudError).toHaveBeenCalledWith(err)
        expect(onError).not.toHaveBeenCalled()
        expect(refreshCloudContext).not.toHaveBeenCalled()
    })

    it('shows any other error', async () => {
        const err = new Error('empty content')
        handleCloudError.mockReturnValue(false)
        const onError = vi.fn()

        await runHeldAction(async () => {
            throw err
        }, onError)

        expect(onError).toHaveBeenCalledWith(err)
    })
})
