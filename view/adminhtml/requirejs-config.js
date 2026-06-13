var config = {
    map: {
        '*': {
            'Magento_Backend/js/media-uploader': 'Venbhas_ImageOptimiser/js/media-uploader-override'
        }
    },
    config: {
        mixins: {
            'Magento_Ui/js/form/element/file-uploader': {
                'Venbhas_ImageOptimiser/js/file-uploader-accept': true
            }
        }
    }
};
