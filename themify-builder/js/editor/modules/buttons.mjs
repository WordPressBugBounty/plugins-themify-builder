(api => {
    "use strict";
    const flexAlign = {
            jc: {
                start: 1,
                center: 1,
                end: 1,
                'space-between': 1,
                'space-around': 1,
                'space-evenly': 1
            },
            ai: {
                baseline: 1,
                start: 1,
                center: 1,
                end: 1,
                stretch: 1
            }
        },
        flexGap = data => {
            const gap = data.btn_g;
            if (gap === undefined || gap === null || gap === '' || isNaN(parseFloat(gap))) {
                return '';
            }
            const unit = data.btn_g_unit === 'px' || data.btn_g_unit === '%' ? data.btn_g_unit : 'em';
            return gap + unit;
        },
        isEventHandlerAttr = name => {
        const local = String(name || '').toLowerCase().split(':').pop();
        return local.startsWith('on');
    };
    api.ModuleButtons = class extends api.Module {
        constructor(fields) {
            super(fields);
        }
        static getOptions() {
            const options = [
                {
                    id: 'content_button',
                    type: 'builder',
                        options: [
                        {
                            id: 'btn_uid',
                            type: 'hidden'
                        },
                        {
                            id: 'label',
                            type: 'text',
                            label: 'text',
                            control: {
                                selector: '[data-name="label"]'
                            }
                        },
                        {
                            id: 'link',
                            type: 'url',
                            label: 'l',
                            binding: {
                                empty: {
                                    hide: [
                                        'link_options',
                                        'button_color_bg'
                                    ]
                                },
                                not_empty: {
                                    show: [
                                        'link_options',
                                        'button_color_bg'
                                    ]
                                }
                            }
                        },
                        {
                            id: 'link_options',
                            type: 'radio',
                            label: 'o_l',
                            link_type: true,
                            option_js: true
                        },
                        {
                            type: 'multi',
                            label: 'lbdim',
                            options: [
                                {
                                    id: 'lightbox_width',
                                    type: 'range',
                                    label: 'w',
                                    control: false,
                                    units: {
                                        px: {
                                            max: 3000
                                        },
                                        '%': ''
                                    }
                                },
                                {
                                    id: 'lightbox_height',
                                    label: 'ht',
                                    control: false,
                                    type: 'range',
                                    units: {
                                        px: {
                                            max: 3000
                                        },
                                        '%': ''
                                    }
                                }
                            ],
                            wrap_class: 'tb_group_element_lightbox lightbox_size'
                        },
                        {
                            id: 'button_color_bg',
                            type: 'layout',
                            label: 'c',
                            class: 'tb_colors',
                            mode: 'sprite',
                            color: true,
                            transparent: true
                        },
                        {
                            id: 'shape',
                            type: 'layout',
                            mode: 'sprite',
                            label: 'shape',
                            options: [
                                { img: 'normall_button', value: 'default', label: 'def' },
                                { img: 'squared_button', value: 'squared', label: 'squared' },
                                { img: 'circle_button', value: 'circle', label: 'circle' },
                                { img: 'rounded_button', value: 'rounded', label: 'rounded' }
                            ],
                            option_js: true
                        },
                        {
                            id: 'background',
                            type: 'layout',
                            mode: 'sprite',
                            label: 'bg',
                            options: [
                                { img: 'normall_button', value: 'default', label: 'def' },
                                { img: 'solid_button', value: 'solid', label: 'solid' },
                                { img: 'outline_button', value: 'outline', label: 'o' }
                            ],
                            option_js: true
                        },
                        {
                            type: 'radio',
                            id: 't',
                            label: 'icon',
                            options: [
                                {
                                    value: 'i',
                                    name: 'icon'
                                },
                                {
                                    value: 'l',
                                    name: 'lt'
                                }
                            ],
                            option_js: true
                        },
                        {
                            id: 'icon',
                            type: 'icon',
                            label: 'icon',
                            wrap_class: 'tb_group_element_i',
                            class: 'fullwidth',
                            binding: {
                                empty: {
                                    hide: 'icon_alignment'
                                },
                                not_empty: {
                                    show: 'icon_alignment'
                                }
                            }
                        },
                        {
                            type: 'lottie',
                            wrap_class: 'tb_group_element_l',
                            binding: {
                                empty: {
                                    hide: 'icon_alignment'
                                },
                                not_empty: {
                                    show: 'icon_alignment'
                                }
                            }
                        },
                        {
                            id: 'icon_alignment',
                            type: 'select',
                            label: 'ialign',
                            options: {
                                left: 'left',
                                right: 'right'
                            }
                        },
                        {
                            type: 'add_fields',
                            label: 'addattr',
                            options: [
                                {
                                    id: 'title',
                                    type: 'text',
                                    label: 'title'
                                },
                                {
                                    id: 'btn_class',
                                    type: 'text',
                                    label: 'aclass',
                                    sanitize: 'custom_css'
                                },
                                {
                                    id: 'id',
                                    type: 'text',
                                    label: 'id',
                                    sanitize: 'id'
                                },
                                {
                                    id: 'onclick',
                                    type: 'text',
                                    label: 'onclick'
                                },
                                {
                                    id: 'custom_attrs',
                                    label: 'cus',
                                    multiple: true
                                }
                            ]
                        }
                    ]
                },
                {
                    type: 'group',
                    label: 'btnapp',
                    display: 'accordion',
                    options: [
                        {
                            id: 'buttons_size',
                            label: 'size',
                            type: 'layout',
                            mode: 'sprite',
                            options: [
                                {
                                    img: 'normall_button',
                                    value: 'normal',
                                    label: 'def'
                                },
                                {
                                    img: 'small_button',
                                    value: 'small',
                                    label: 'sml'
                                },
                                {
                                    img: 'large_button',
                                    value: 'large',
                                    label: 'lrg'
                                },
                                {
                                    img: 'xlarge_button',
                                    value: 'xlarge',
                                    label: 'xlrg'
                                }
                            ],
                            control: {
                                classSelector: ''
                            }
                        },
                        {
                            id: 'buttons_shape',
                            type: 'layout',
                            mode: 'sprite',
                            label: 'shape',
                            options: [
                                {
                                    img: 'normall_button',
                                    value: 'normal',
                                    label: 'def'
                                },
                                {
                                    img: 'squared_button',
                                    value: 'squared',
                                    label: 'squared'
                                },
                                {
                                    img: 'circle_button',
                                    value: 'circle',
                                    label: 'circle'
                                },
                                {
                                    img: 'rounded_button',
                                    value: 'rounded',
                                    label: 'rounded'
                                }
                            ],
                            control: {
                                classSelector: ''
                            }
                        },
                        {
                            id: 'buttons_style',
                            type: 'layout',
                            mode: 'sprite',
                            label: 'bg',
                            options: [
                                {
                                    img: 'solid_button',
                                    value: 'solid',
                                    label: 'solid'
                                },
                                {
                                    img: 'outline_button',
                                    value: 'outline',
                                    label: 'o'
                                },
                                {
                                    img: 'transparent_button',
                                    value: 'transparent',
                                    label: 'transparent'
                                }
                            ],
                            control: {
                                classSelector: ''
                            }
                        },
                        {
                            id: 'btn_d',
                            type: 'radio',
                            label: 'disp',
                            option_js: true,
                            default: 'inline',
                            options: [
                                {
                                    value: 'inline',
                                    name: 'inbl'
                                },
                                {
                                    value: 'flex',
                                    name: 'flex'
                                }
                            ]
                        },
                        {
                            id: 'display',
                            type: 'layout',
                            mode: 'sprite',
                            label: '',
                            wrap_class: 'tb_group_element_inline',
                            options: [
                                {
                                    img: 'horizontal_button',
                                    value: 'buttons-horizontal',
                                    label: 'hrztal'
                                },
                                {
                                    img: 'vertical_button',
                                    value: 'buttons-vertical',
                                    label: 'vertical'
                                }
                            ],
                            control: {
                                classSelector: ''
                            }
                        },
                        {
                            id: 'btn_jc',
                            type: 'icon_radio',
                            label: 'jc',
                            jc: true,
                            default: 'inherit',
                            no_toggle: 1,
                            wrap_class: 'tb_group_element_flex'
                        },
                        {
                            id: 'btn_ai',
                            type: 'icon_radio',
                            label: 'ai',
                            ai: true,
                            default: 'inherit',
                            no_toggle: 1,
                            wrap_class: 'tb_group_element_flex'
                        },
                        {
                            id: 'btn_g',
                            type: 'range',
                            label: 'gap',
                            default_unit: 'em',
                            wrap_class: 'tb_group_element_flex',
                            units: {
                                em: {
                                    max: 50
                                },
                                px: {
                                    max: 1000
                                },
                                '%': ''
                            }
                        },
                        {
                            id: 'fullwidth_button',
                            type: 'toggle_switch',
                            label: 'fw',
                            options: {
                                on: {
                                    name: 'buttons-fullwidth'
                                }
                            },
                            binding: {
                                checked: {
                                    hide: [
                                        'btn_d',
                                        'display',
                                        'btn_jc',
                                        'btn_ai',
                                        'btn_g'
                                    ]
                                },
                                not_checked: {
                                    show: [
                                        'btn_d',
                                        'display',
                                        'btn_jc',
                                        'btn_ai',
                                        'btn_g'
                                    ]
                                }
                            }
                        },
                        {
                            id: 'nofollow_link',
                            type: 'toggle_switch',
                            label: 'nfollow',
                            options: {
                                on: {
                                    name: 'yes'
                                }
                            },
                            help: 'nfollowh',
                            control: false
                        },
                        {
                            id: 'download_link',
                            type: 'toggle_switch',
                            label: 'dwnable',
                            options: {
                                on: {
                                    name: 'yes'
                                }
                            },
                            help: 'dwnablef',
                            control: false
                        }
                    ]
                },
                {
                    type: 'custom_css_id',
                    custom_css: 'css_button'
                }
            ];
            // The server enforces the same restriction when saving.
            // Hide the executable handler control for users who cannot edit it.
            if (!themifyBuilder.allow_button_script) {
                const fields = options[0].options.find(field => field.type === 'add_fields');
                if (fields) {
                    fields.options = fields.options.filter(field => field.id !== 'onclick');
                }
            }
            return options;
        }
        static default(){
            return {
                    btn_d: 'flex',
                    content_button: [{
                        label: i18n.btntext,
                        link: 'https://themify.me/',
                        button_color_bg: 'accent-color'
                    }
                ]
            };
        }
        static builderSave(settings){
            const def={
                buttons_size:'normal',
                buttons_shape:'normal',
                buttons_style:'solid',
                display:'buttons-horizontal'
            },
            btns=settings.content_button,
            units=['f_s_bic','f_s_h_bic'];
            for( let key in def){
                if(settings[key]===def[key]){
                    delete settings[key];
                }
            }
            if(settings.btn_d!=='flex'){
                delete settings.btn_d;
            }
            if(!flexAlign.jc[settings.btn_jc]){
                delete settings.btn_jc;
            }
            if(!flexAlign.ai[settings.btn_ai]){
                delete settings.btn_ai;
            }
            if(!flexGap(settings)){
                delete settings.btn_g;
                delete settings.btn_g_unit;
            }
            else if(settings.btn_g_unit!=='px' && settings.btn_g_unit!=='em' && settings.btn_g_unit!=='%'){
                settings.btn_g_unit='em';
            }
            if(settings.fullwidth_button){
                delete settings.display;
                delete settings.btn_d;
                delete settings.btn_jc;
                delete settings.btn_ai;
                delete settings.btn_g;
                delete settings.btn_g_unit;
            }
            if(btns){
                const btnDef={
                    icon_alignment:'left',
                    lightbox_width_unit:'px',
                    lightbox_height_unit:'px',
                    button_color_bg:'default',
                    link_options:'regular',
                    t:'i',
                    shape:'default',
                    background:'default'
                },
                lottieDel= [
                    'st',
                    'count',
                    'sp',
                    'dir',
                    'seg',
                    'fid',
                    'r',
                    'lp'
                ];
                for(let i=btns.length-1;i>-1;--i){
                    let btn=btns[i];
                    for( let key in btnDef){
                        if(btn[key]===btnDef[key]){
                            delete btn[key];
                        }
                    }
                    if(btn.btn_class){
                        const fake={value:btn.btn_class};
                        api.Forms.getValidator('custom_css')(fake);
                        if(fake.value){
                            btn.btn_class=fake.value;
                        }
                        else{
                            delete btn.btn_class;
                        }
                    }
                    if(btn.id){
                        btn.id=btn.id.trim().replace(/\s+/g,'-').replace(/[^a-zA-Z0-9\-\_]/g,'');
                        while(btn.id && !isNaN(btn.id[0])){
                            btn.id=btn.id.substring(1);
                        }
                        if(!btn.id){
                            delete btn.id;
                        }
                    }
                    let customAttrs=btn.custom_attrs;
                    if(typeof customAttrs==='string' && customAttrs!==''){
                        try{
                            customAttrs=JSON.parse(customAttrs);
                        }catch(e){
                            customAttrs=[];
                        }
                    }
                    if(!Array.isArray(customAttrs)){
                        customAttrs=[];
                    }
                    if(!customAttrs.length && btn.custom_attr_name){
                        customAttrs=[{
                            name:btn.custom_attr_name,
                            value:btn.custom_attr_value||''
                        }];
                    }
                    delete btn.custom_attr_name;
                    delete btn.custom_attr_value;
                    if(customAttrs.length){
                        const cleaned=[],
                            used={};
                        for(let j=0;j<customAttrs.length;++j){
                            let name=(customAttrs[j].name||'').trim().replace(/\s+/g,'-').replace(/[^a-zA-Z0-9_:\-.]/g,'');
                            while(name && !/^[a-zA-Z_:]/.test(name[0])){
                                name=name.substring(1);
                            }
                            if(name && !used[name] && (themifyBuilder.allow_button_script || !isEventHandlerAttr(name))){
                                used[name]=true;
                                cleaned.push({
                                    name,
                                    value:customAttrs[j].value||''
                                });
                            }
                        }
                        if(cleaned.length){
                            btn.custom_attrs=cleaned;
                        }
                        else{
                            delete btn.custom_attrs;
                        }
                    }
                    else{
                        delete btn.custom_attrs;
                    }
                    if(!btn.link){
                        delete btn.link_options;
                        delete btn.button_color_bg;
                    }
                    if(btn.link_options!=='lightbox'){
                        delete btn.lightbox_width;
                        delete btn.lightbox_height;
                    }
                    if(!btn.lightbox_width){
                        delete btn.lightbox_width_unit;
                    }
                    if(!btn.lightbox_height){
                        delete btn.lightbox_height_unit;
                    }
                    if(btn.t==='l'){
                        delete btn.icon;
                    }
                    else{
                        delete btn.path;
                    }
                    if(!btn.path){
                        for(let i=lottieDel.length-1;i>-1;--i){
                            if(btn[lottieDel[i]]!==undefined){
                                delete btn[lottieDel[i]];
                            }
                        }
                    }
                }
            }
            for(let bps=api.breakpointsReverse,i=bps.length-1;i>-1;--i){
                let bp=bps[i];
                //Image Gradient
                this.clearImageGradient('background_image','background_color','background_repeat','background_position',bp,settings);
                this.clearImageGradient('gb_i_h','gbg_c_h','gb_r_h','gb_p_h',bp,settings);
                this.clearImageGradient('b_i','button_background_color','b_r','b_p',bp,settings);
                this.clearImageGradient('bl_i','button_hover_background_color','bl_r','bl_p',bp,settings);
                this.clearImageGradient('bic_b_i','bic_b_c','bic_b_r','bic_b_p',bp,settings);
                this.clearImageGradient('bic_b_i_h','bic_h_b_c','bic_b_r_h','bic_b_p_h',bp,settings);
                //Font color
                this.clearFontColor('font_color_type','font_color','font_gradient_color',bp,settings);
                this.clearFontColor('f_c_t_h','f_c_h','f_g_c_h',bp,settings);
                //Text Shadow
                this.clearShadow('text-shadow',0,bp,settings);
                this.clearShadow('t_sh_h',0,bp,settings);
                //paddings
                this.clearPadding('padding',bp,settings);
                this.clearPadding('p_h',bp,settings);
                this.clearPadding('padding_link',bp,settings);
                this.clearPadding('p_l_h',bp,settings);
                this.clearPadding('p_i_bic',bp,settings);
                this.clearPadding('p_i_bic_h',bp,settings);
                //margin
                this.clearPadding('margin',bp,settings);
                this.clearPadding('m_h',bp,settings);
                this.clearPadding('link_margin',bp,settings);
                this.clearPadding('l_m_h',bp,settings);
                this.clearPadding('m_i_bic',bp,settings);
                this.clearPadding('m_i_bic_h',bp,settings);
                //border-radius
                this.clearPadding('b_ra',bp,settings);
                this.clearPadding('r_c_h',bp,settings);
                this.clearPadding('l_b_r_c',bp,settings);
                this.clearPadding('l_b_r_c_h',bp,settings);
                this.clearPadding('rc_i_bic',bp,settings);
                this.clearPadding('rc_i_bic_h',bp,settings);
                //border
                this.clearBorder('border',bp,settings);
                this.clearBorder('b_h',bp,settings);
                this.clearBorder('link_border',bp,settings);
                this.clearBorder('l_b_h',bp,settings);
                this.clearBorder('b_i_bic',bp,settings);
                this.clearBorder('b_i_bic_h',bp,settings);
                //filters
                this.clearFilter('bl_m','css_f',bp,settings);
                this.clearFilter('_h','css_f_h',bp,settings);
                //width,height
                this.clearWidth('w',bp,settings);
                this.clearWidth('ht',bp,settings,1);
                //Box Shadow
                this.clearShadow('b_sh',1,bp,settings);
                this.clearShadow('sh_h',1,bp,settings);
                this.clearShadow('l_b_sh',1,bp,settings);
                this.clearShadow('l_b_sh_h',1,bp,settings);
                this.clearShadow('sh_i_bic',1,bp,settings);
                this.clearShadow('sh_i_bic_h',1,bp,settings);
                //position
                this.clearPosition('po',bp,settings);
                //transform
                this.clearTransform('tr',bp,settings);
                this.clearTransform('tr-h',bp,settings);
                //units
                this.clearUnits(units,bp,settings);
            }
            super.builderSave(settings);
        }
        _getItem(item,data){
            let buttonWrap = createElement('','module-buttons-item tf_in_flx tf_rel tb_is_repeat'),
                icon = item.t !== 'l' ? (item.icon ? api.Helper.getIcon(item.icon) : '') : api.Helper.getLottie(item, 'parent'),
                align=item.icon_alignment || 'left',
                iconEl = icon ? createElement('em') : undefined,
                constructor=this.constructor;


            iconEl?.appendChild(icon);

            if (item.link) {
                let color = !item.button_color_bg || item.button_color_bg === 'default' ? 'tb_default_color' : item.button_color_bg,
                    itemClasses = ['ui','builder_button','tf_in_flx',color],
                    link;
                if(item.shape && item.shape !== 'default'){
                    itemClasses.push(item.shape);
                }
                if(item.background && item.background !== 'default'){
                    itemClasses.push(item.background);
                }
                link = constructor._setEditableContent(createElement('a',{href:item.link,class:itemClasses.join(' ')}),'label',item.label,'','content_button');
                if (item.id) {
                    link.id = item.id;
                }
                if (item.title) {
                    link.title = item.title;
                }
                if (item.btn_class) {
                    link.className += ' ' + item.btn_class;
                }
                if (item.onclick && String(item.onclick_trusted) !== '0') {
                    link.setAttribute('onclick', item.onclick);
                }
                let customAttrs = item.custom_attrs;
                if (typeof customAttrs === 'string' && customAttrs !== '') {
                    try {
                        customAttrs = JSON.parse(customAttrs);
                    } catch (e) {
                        customAttrs = [];
                    }
                }
                if (!Array.isArray(customAttrs) && item.custom_attr_name) {
                    customAttrs = [{
                        name: item.custom_attr_name,
                        value: item.custom_attr_value || ''
                    }];
                }
                if (Array.isArray(customAttrs)) {
                    const used = {};
                    for (let i = 0; i < customAttrs.length; ++i) {
                        let name = (customAttrs[i].name || '').trim().replace(/\s+/g, '-');
                        if (name && /^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/.test(name) && !used[name]) {
                            used[name] = true;
                            link.setAttribute(name, customAttrs[i].value || '');
                        }
                    }
                }
                if (data.download_link === 'yes') {
                    link.setAttribute('download', 1);
                }
                if (iconEl) {
                    align === 'right' ? link.appendChild(iconEl):link.prepend(iconEl);
                }
                buttonWrap.appendChild(link);
            } 
            else {
                buttonWrap.appendChild(constructor._setEditableContent(createElement('span','tf_inline_b tf_vmiddle'),'label',item.label,'','content_button'));
                if (iconEl) {
                    align === 'right' ?  buttonWrap.appendChild(iconEl):buttonWrap.prepend(iconEl);
                }
            }
            buttonWrap.appendChild(createElement('',{role:'button',title:'Delete Button',class:'tb_del_btn tb_del_mbtn tf_close tb_disable_sorting'}));
            return buttonWrap;
        }
        preview(data) {
            const {content_button:arr=[],buttons_size,buttons_shape} = data,
                module =createElement(),
                classes = ['module', 'module-buttons'];

            if (data.css_button) {
                classes.push(data.css_button);
            }
            if (buttons_size && buttons_size!== 'normal') {
                classes.push(buttons_size);
            }
            if (buttons_shape && buttons_shape !== 'normal') {
                classes.push(buttons_shape);
            }
            if (data.buttons_style) {
                classes.push(data.buttons_style);
            }
            if (data.fullwidth_button) {
                classes.push(data.fullwidth_button);
            }
            else if (data.btn_d === 'flex') {
                classes.push('buttons-flex');
            }
            else if (data.display) {
                classes.push(data.display);
            }
            module.tfOn(_CLICK_,e=>{
                const target=e.target,
                    cl=target?.classList;
                if(cl.contains('tb_add_mbtn') || cl.contains('tb_del_mbtn')){
                    e.stopPropagation();
                    if(cl.contains('tb_add_mbtn')){
                        if(api.activeModel?.id===this.id){
                            Themify.triggerEvent(api.LightBox.el.querySelector('.tb_row_js_wrapper > .add_new'),e.type);
                        }
                        else{
                            api.undoManager.start('inlineAdd');
                            const settings=this.get('mod_settings'),
                            def=this.constructor.default().content_button?.[0] || {},
                            item=this._getItem(def,settings);
                            settings.content_button??=[];
                            settings.content_button.push(def);
                            target.parentNode.after(item);
                            item.appendChild(target);
                            this.set('mod_settings',settings);
                            api.undoManager.end('inlineAdd');
                        }
                    }
                    else{
                        const item=target.closest('.module-buttons-item'),
                            index=Themify.convert(item.parentNode.tfClass('module-buttons-item')).indexOf(item);
                        if(index!==-1){
                            if(api.activeModel?.id===this.id){
                                Themify.triggerEvent(api.LightBox.el.tfClass('tb_delete_row')[index],e.type);
                            }
                            else{
                                api.undoManager.start('inlineDelete');
                                const settings=this.get('mod_settings'),
                                    addBtn=item.tfClass('tb_add_mbtn')[0];
                                settings.content_button.splice(index, 1); 
                                this.set('mod_settings',settings);
                                if(addBtn){
                                    item.previousElementSibling?.appendChild(addBtn);
                                }
                                item.remove();
                                api.undoManager.end('inlineDelete');
                            }
                        }
                    }
                }
            },{passive:true})
            .className = classes.join(' ');
            if (!data.fullwidth_button && data.btn_d === 'flex') {
                const gap = flexGap(data);
                if (flexAlign.jc[data.btn_jc]) {
                    module.style.setProperty('--tb_b_jc', data.btn_jc);
                }
                if (flexAlign.ai[data.btn_ai]) {
                    module.style.setProperty('--tb_b_ai', data.btn_ai);
                }
                if (gap) {
                    module.style.setProperty('--tb_b_g', gap);
                }
            }
    
            for (let i = 0,len=arr.length; i < len; ++i) {
                let item=this._getItem(arr[i],data);
                if((len -1)===i){
                    item.appendChild(createElement('span',{role:'button',title:'Add Button',class:'tb_add_btn tb_add_mbtn tf_plus_icon tb_disable_sorting'}));
                }
                module.appendChild(item);
            }
            return module;
        }
    };
})(tb_app);